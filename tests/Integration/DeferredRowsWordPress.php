<?php

declare(strict_types=1);

// Run with WP-CLI and ACF Pro. All values live in the request's block meta.

use CloakWP\AcfPerformance\Forms\DeferredRows;
use Extended\ACF\Fields\{Group, Repeater, Text};
use Extended\ACF\Location;

$settings = register_extended_field_group([
    'title' => 'Deferred row test',
    'key' => 'deferred_row_test',
    'location' => [Location::where('post_type', 'page')],
    'fields' => [
        Repeater::make('Speakers')->layout('block')->withSettings(['cloakwp_row_labels' => ['bio_name']])
            ->fields([Group::make('Bio')->fields([Text::make('Name')])]),
    ],
]);
$field = acf_get_field($settings['fields'][0]['key']);
$group = $field['sub_fields'][0];
$text = $group['sub_fields'][0];
$key = $field['key'];
$data = ['speakers' => 2, '_speakers' => $key];
foreach (['Harriet', 'Irene'] as $i => $name) {
    $data["speakers_{$i}_bio"] = '';
    $data["_speakers_{$i}_bio"] = $group['key'];
    $data["speakers_{$i}_bio_name"] = $name;
    $data["_speakers_{$i}_bio_name"] = $text['key'];
}
$fields = [$field];
$id = 'block_people';
acf_setup_meta($data, $id, true);
acf_prefix_fields($fields, 'acf-' . $id);
try {
    $compact = DeferredRows::fields($fields, $data);
    ob_start();
    acf_render_fields($compact, $id);
    $html = ob_get_clean();
    if (!str_contains($html, 'data-cloakwp-rows=') || substr_count($html, 'data-event="collapse-row"') !== 3
        || str_contains($html, 'data-name="bio"') || str_contains($html, 'Irene')) {
        throw new RuntimeException('Expected two handles, an empty template and no saved controls or content.');
    }

    $row = DeferredRows::row($fields, $data, $id, $key, 'row-1');
    $clone = DeferredRows::row($fields, $data, $id, $key, 'acfcloneindex');
    $prefix = "acf-block_people[$key]";
    if (!str_contains($row, $prefix . "[row-1][{$group['key']}][{$text['key']}]")
        || !str_contains($row, 'Irene') || str_contains($row, 'Harriet') || str_contains($row, 'acfcloneindex')
        || !str_contains($clone, $prefix . '[acfcloneindex]') || str_contains($clone, 'Irene') || str_contains($clone, 'Harriet')) {
        throw new RuntimeException('A row request returned the wrong inputs.');
    }

    foreach ([[$key, 'row-2'], [$key, 'row-01'], [$key, '-1'], [$key, 'row-0[]'], [$text['key'], 'row-0']] as $args) {
        if (DeferredRows::row($fields, $data, $id, ...$args) !== null) {
            throw new RuntimeException('Accepted an unknown field or row.');
        }
    }
} finally {
    acf_reset_meta($id);
}
echo "Deferred repeater checks passed.\n";
