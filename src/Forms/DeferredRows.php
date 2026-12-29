<?php

declare(strict_types=1);

namespace CloakWP\ACF\Forms;

use ACF_Repeater_Table;

/** Keep native ACF row handles, loading the controls only on expand or add. */
final class DeferredRows
{
    // ACF uses this value both to enable the native toggle and to find
    // a subfield to leave visible. The summary button replaces that subfield.
    private const SUMMARY = 'cloakwp_summary';

    public static function moduleUrl(): string
    {
        $root = dirname(__DIR__, 2);
        $script = 'js/deferred-rows.js';
        return add_query_arg('ver', filemtime($root . '/' . $script),
            plugins_url($script, $root . '/cloakwp-acf-abstractions.php'));
    }

    /**
     * Project the structure only. Values are already present in the editor's
     * saved block, including values that are absent on some rows.
     */
    public static function fields(array $fields, array $data): array
    {
        foreach ($fields as $index => $field) {
            $plan = self::plan($field, $data);
            if (!$plan) {
                continue;
            }
            $fields[$index]['wrapper']['data-cloakwp-rows'] = wp_json_encode($plan);
            $fields[$index]['collapsed'] = self::SUMMARY;
            $fields[$index]['value'] = array_fill(0, $plan['count'], []);
            $fields[$index]['sub_fields'] = [];
        }
        return $fields;
    }

    /** Resolve a requested row against the original, prefixed fields for this block. */
    public static function row(array $fields, array $data, string $postId, string $key, string $row): ?string
    {
        foreach ($fields as $field) {
            if ($field['key'] !== $key || !($plan = self::plan($field, $data))) {
                continue;
            }
            $index = 'acfcloneindex';
            $values = [];
            if ($row !== $index) {
                if (!preg_match('/^row-(0|[1-9][0-9]*)$/D', $row, $match) || (int) $match[1] >= $plan['count']) {
                    return null;
                }
                $index = (int) $match[1];
                $values = acf_get_value($postId, $field)[$index] ?? null;
                if (!is_array($values)) {
                    return null;
                }
            }
            $field['collapsed'] = self::SUMMARY;
            $field['value'] = [];
            $prepared = acf_prepare_field($field);
            if (!$prepared) {
                return null;
            }
            return (new ACF_Repeater_Table($prepared))->row($index, $values, true);
        }
        return null;
    }

    /** @return array{count: int, paths: array<string, list<string>>, labels: list<string>}|null */
    private static function plan(array $field, array $data): ?array
    {
        $labels = $field['cloakwp_row_labels'] ?? null;
        if (!$labels || !is_array($labels) || !array_is_list($labels) || array_filter($labels, 'is_string') !== $labels
            || ($field['type'] ?? null) !== 'repeater'
            || !in_array($field['layout'], ['block', 'row'], true) || !empty($field['pagination'])
            || !empty($field['conditional_logic']) || !empty($field['conditions'])
            || !empty($field['collapsed']) || (int) $field['max'] === 1 || empty($field['sub_fields'])
        ) {
            return null;
        }

        $name = $field['name'];
        $count = filter_var($data[$name] ?? null, FILTER_VALIDATE_INT);
        if (($data['_' . $name] ?? null) !== $field['key'] || $count === false || $count < $field['min']
            || ($field['max'] && $count > $field['max']) || $count < 0 || $count > count($data)
        ) {
            return null;
        }

        $schema = [];
        if (!self::index($schema, $field['sub_fields']) || array_diff($labels, array_keys($schema))) {
            return null;
        }

        // A changed schema or an unfamiliar value needs the full native form.
        for ($i = 0; $i < $count; $i++) {
            $found = false;
            foreach ($schema as $suffix => [$type, $path]) {
                $input = "{$name}_{$i}_{$suffix}";
                if (!array_key_exists($input, $data)) {
                    continue;
                }
                if (($data['_' . $input] ?? null) !== end($path) || !self::supported($type, $data[$input])) {
                    return null;
                }
                $found = true;
            }
            if (!$found) {
                return null;
            }
        }
        $paths = array_map(static fn(array $item) => $item[1], $schema);
        return compact('count', 'paths', 'labels');
    }

    private static function supported(string $type, mixed $value): bool
    {
        if ($type !== 'link') {
            return is_scalar($value);
        }
        return $value === '' || (is_array($value) && !array_diff(array_keys($value), ['title', 'url', 'target'])
            && array_filter($value, 'is_scalar') === $value);
    }

    /** Translate flattened ACF names into native nested input paths. */
    private static function index(array &$schema, array $fields, string $prefix = '', array $parents = []): bool
    {
        foreach ($fields as $field) {
            $type = $field['type'];
            if (in_array($type, ['accordion', 'tab', 'message'], true)) {
                continue;
            }
            $name = $prefix . $field['name'];
            $path = [...$parents, $field['key']];
            if ($type === 'group') {
                if (!self::index($schema, $field['sub_fields'] ?? [], $name . '_', $path)) {
                    return false;
                }
            } elseif (in_array($type, [
                'text', 'textarea', 'wysiwyg', 'true_false', 'image', 'post_object', 'link',
                'radio', 'button_group', 'select', 'number', 'email', 'url',
            ], true) && empty($field['multiple']) && !isset($schema[$name])) {
                $schema[$name] = [$type, $path];
            } else {
                return false;
            }
        }
        return true;
    }
}
