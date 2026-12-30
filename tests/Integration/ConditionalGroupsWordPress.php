<?php

declare(strict_types=1);

// Run with WP-CLI and ACF Pro. All fixtures are local to this request.

use CloakWP\ACF\BlockRegistry;
use CloakWP\ACF\Fields\InnerBlocks;
use CloakWP\AcfPerformance\Forms\ConditionalGroups;
use Extended\ACF\ConditionalLogic;
use Extended\ACF\Fields\{ButtonGroup, Group, Repeater, Text};
use Extended\ACF\Location;

$settings = register_extended_field_group([
    'title' => 'Conditional form test',
    'key' => 'conditional_form_test',
    'location' => [Location::where('post_type', 'page')],
    'fields' => [
        ButtonGroup::make('Display')->choices(['list' => 'List', 'map' => 'Map']),
        Group::make('Positions')->fields([
            Text::make('Caption'),
            Repeater::make('Pins')->fields([InnerBlocks::make('Notes')]),
        ])->conditionalLogic([ConditionalLogic::where('display', '==', 'map')]),
    ],
]);
$loads = 0;
BlockRegistry::getInstance()->deferCatalog(static function () use (&$loads) {
    $loads++;
    return [];
});
[$display, $group] = $settings['fields'];
$data = ['display' => 'list', '_display' => $display['key']];
$load = static fn() => [acf_get_field($display['key']), acf_get_field($group['key'])];
$active = ConditionalGroups::fields($data, $load);
if ($loads !== 0 || $active[1]['sub_fields'] !== []) {
    throw new RuntimeException('An inactive group loaded the nested block catalog.');
}

$render = static function (array $fields) use ($data): string {
    acf_setup_meta($data, 'block_fixture', true);
    acf_prefix_fields($fields, 'acf-block_fixture');
    ob_start();
    try {
        acf_render_fields($fields, 'block_fixture');
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
        acf_reset_meta('block_fixture');
    }
};
$html = $render($active);
if (!str_contains($html, 'data-cloakwp-deferred-group="1"') || str_contains($html, 'data-name="caption"')) {
    throw new RuntimeException('Expected a conditional group wrapper with no rendered children.');
}

// A subsequent request starts with fresh hydrated fields.
acf_get_store('fields')->reset();
$requested = ConditionalGroups::fields($data, $load, [$group['key']]);
$html = $render($requested);
if ($loads !== 1 || count($requested) !== 1 || !str_contains($html, 'data-name="caption"')
    || str_contains($html, 'data-name="display"') || str_contains($html, 'data-cloakwp-deferred-group')) {
    throw new RuntimeException('Expected only the requested group with its normal children.');
}
echo "Conditional group checks passed.\n";
