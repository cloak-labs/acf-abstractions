<?php

declare(strict_types=1);

namespace CloakWP\ACF\Tests\FieldTree;

use CloakWP\ACF\Forms\DeferredRows;
use PHPUnit\Framework\TestCase;

final class DeferredRowsTest extends TestCase
{
    private const REPEATER = [
        'type' => 'repeater', 'name' => 'people', 'key' => 'field_people',
        'layout' => 'block', 'min' => 0, 'max' => 4,
        'cloakwp_row_labels' => ['bio_heading'],
        'wrapper' => ['class' => 'people'],
        'sub_fields' => [
            ['type' => 'true_false', 'key' => 'field_toggle', 'name' => 'enabled'],
            ['type' => 'group', 'key' => 'field_bio', 'name' => 'bio', 'sub_fields' => [
                ['type' => 'accordion'],
                ['type' => 'text', 'key' => 'field_title', 'name' => 'heading'],
                ['type' => 'link', 'key' => 'field_link', 'name' => 'link'],
            ]],
        ],
    ];
    private const VALUES = [
        'people' => 2, '_people' => 'field_people',
        'people_0_enabled' => '0', '_people_0_enabled' => 'field_toggle',
        'people_1_bio_heading' => 'Saved name', '_people_1_bio_heading' => 'field_title',
        'people_1_bio_link' => ['url' => '/abc'], '_people_1_bio_link' => 'field_link',
    ];

    public function testProjectsAFieldMapWithoutRenderingOrSendingTheValues(): void
    {
        $other = ['type' => 'text', 'key' => 'field_reference'];
        [$otherField, $field] = DeferredRows::fields([$other, self::REPEATER], self::VALUES);
        self::assertSame($other, $otherField);
        self::assertSame([[], []], $field['value']);
        self::assertSame([], $field['sub_fields']);
        self::assertSame('people', $field['wrapper']['class']);
        $meta = $field['wrapper']['data-cloakwp-rows'];
        self::assertStringNotContainsString('Saved name', $meta);
        self::assertSame([
            'count' => 2,
            'paths' => [
                'enabled' => ['field_toggle'],
                'bio_heading' => ['field_bio', 'field_title'],
                'bio_link' => ['field_bio', 'field_link'],
            ],
            'labels' => ['bio_heading'],
        ], json_decode($meta, true));
    }

    public function testUnsupportedRepeatersKeepTheirNativeForm(): void
    {
        foreach ([
            ['cloakwp_row_labels' => null], ['cloakwp_row_labels' => ['missing']],
            ['layout' => 'table'], ['pagination' => true], ['collapsed' => 'field_title'],
            ['min' => 3], ['max' => 1], ['conditional_logic' => [[['operator' => '==']]]],
            ['sub_fields' => [...self::REPEATER['sub_fields'], ['type' => 'repeater', 'key' => 'field_items', 'name' => 'items']]],
        ] as $override) {
            $fields = [$override + self::REPEATER];
            self::assertSame($fields, DeferredRows::fields($fields, self::VALUES));
        }
    }

    public function testStaleReferencesAndUnexpectedShapesDoNotUseSummaries(): void
    {
        foreach ([
            ['_people' => 'field_moved'], ['_people_0_enabled' => 'field_old'],
            ['people' => 3], ['people' => '2.5'], ['people' => -1],
            ['people_1_bio_heading' => ['unexpected']], ['people_1_bio_link' => ['extra' => 'unknown']],
        ] as $override) {
            self::assertSame([self::REPEATER], DeferredRows::fields([self::REPEATER], $override + self::VALUES));
        }
    }
}
