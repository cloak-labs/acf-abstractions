<?php

declare(strict_types=1);

namespace CloakWP\ACF\Forms;

/** Find mutually exclusive, top-level groups in a saved ACF form. */
final class ConditionalGroups
{
    /** A standalone module for forms inside a data-cloakwp-form container. */
    public static function moduleUrl(): string
    {
        $root = dirname(__DIR__, 2);
        $script = 'js/conditional-fields.js';
        return add_query_arg('ver', filemtime($root . '/' . $script),
            plugins_url($script, $root . '/cloakwp-acf-abstractions.php'));
    }

    /**
     * Return the active fields and native wrappers for the others, or resolve
     * a subsequent request against the same saved values and field definitions.
     *
     * @param callable(): list<array> $load
     * @param list<string> $requested
     * @return list<array> An empty list signals a stale or unknown selection.
     */
    public static function fields(array $data, callable $load, array $requested = []): array
    {
        $fields = $requested ? $load() : self::loadActive($data, $load);
        $inactive = self::inactive($fields, $data);
        if ($requested) {
            $groups = array_intersect_key($inactive, array_flip($requested));
            return count($groups) === count($requested) ? array_values($groups) : [];
        }

        // The wrapper keeps ACF's field key and live conditional listeners.
        foreach ($fields as $index => $field) {
            if (isset($inactive[$field['key']])) {
                $fields[$index]['wrapper']['data-cloakwp-deferred-group'] = '1';
                $fields[$index]['sub_fields'] = [];
                $fields[$index]['value'] = [];
            }
        }
        return $fields;
    }

    /**
     * Only defer groups controlled by one known, single-choice sibling.
     * ACF remains responsible for evaluating the live conditions in the editor.
     *
     * @return array<string, array> Inactive groups by field key.
     */
    private static function inactive(array $fields, array $data): array
    {
        $choices = [];
        foreach ($fields as $field) {
            if (!in_array($field['type'] ?? null, ['button_group', 'radio', 'select'], true)
                || !empty($field['multiple']) || !empty($field['conditional_logic'])
                || empty($field['choices']) || !empty($field['conditions'])
            ) {
                continue;
            }
            $name = $field['name'] ?? '';
            $value = $data[$name] ?? null;
            if ($name !== '' && isset($field['key']) && ($data['_' . $name] ?? null) === $field['key'] && is_scalar($value)
                && (string) $value !== '' && isset($field['choices'][(string) $value])
            ) {
                $choices[$field['key']] = [(string) $value, $field['choices']];
            }
        }

        $inactive = [];
        foreach ($fields as $field) {
            $logic = $field['conditional_logic'] ?? null;
            if (($field['type'] ?? null) !== 'group' || empty($field['key'])
                || !empty($field['conditions']) || !is_array($logic) || count($logic) !== 1
                || !is_array($logic[0] ?? null) || count($logic[0]) !== 1
            ) {
                continue;
            }
            $rule = $logic[0][0] ?? [];
            $source = $choices[$rule['field'] ?? ''] ?? null;
            if (!$source || ($rule['operator'] ?? null) !== '==' || !is_scalar($rule['value'] ?? null)) {
                continue;
            }
            [$current, $options] = $source;
            $wanted = (string) $rule['value'];
            if ($wanted !== '' && $current !== $wanted && isset($options[$wanted])) {
                $inactive[$field['key']] = $field;
            }
        }
        return $inactive;
    }

    /** Avoid building a complete block catalog solely for an inactive group. */
    private static function loadActive(array $data, callable $load): array
    {
        $filter = static function (bool $enabled, array $field) use ($data): bool {
            if (!$enabled) {
                return false;
            }
            // Only consider the top-level parent. A repeater can contain
            // multiple rows with different values for the same field key.
            $seen = [];
            while (isset($field['parent']) && !isset($seen[$field['parent']])) {
                $seen[$field['parent']] = true;
                $parent = acf_get_local_field($field['parent']);
                if (!$parent) {
                    break;
                }
                $field = $parent;
            }
            $key = $field['conditional_logic'][0][0]['field'] ?? null;
            $source = is_string($key) ? acf_get_local_field($key) : null;
            return !$source || !isset($source['parent']) || $source['parent'] !== ($field['parent'] ?? null)
                || !self::inactive([$source, $field], $data);
        };

        add_filter('cloakwp/acf/inner_blocks/load_layouts', $filter, 20, 2);
        try {
            return $load();
        } finally {
            remove_filter('cloakwp/acf/inner_blocks/load_layouts', $filter, 20);
        }
    }
}
