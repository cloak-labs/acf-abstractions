<?php

declare(strict_types=1);

namespace CloakWP\ACF\Tests\FieldTree;

use CloakWP\ACF\Forms\ConditionalGroups;
use PHPUnit\Framework\TestCase;

final class ConditionalGroupsTest extends TestCase
{
    private const DATA = ['display' => 'list', '_display' => 'field_mode'];
    private const CHOICE = [
        'name' => 'display', 'key' => 'field_mode', 'type' => 'button_group',
        'choices' => ['list' => 'List', 'map' => 'Map'],
    ];

    private function group(string $name, string $option): array
    {
        return [
            'type' => 'group', 'key' => 'field_' . $name, 'name' => $name,
            'conditional_logic' => [[['field' => 'field_mode', 'operator' => '==', 'value' => $option]]],
            'sub_fields' => [['type' => 'text', 'name' => 'caption']],
            'wrapper' => ['class' => 'custom'],
        ];
    }

    public function testPreservesOrderAndConditionsAndResolvesOnlyMissingGroups(): void
    {
        $list = $this->group('rows', 'list');
        $map = $this->group('pins', 'map');
        $zoom = $this->group('zoom', 'map');
        $load = fn() => [self::CHOICE, $list, $map, $zoom];
        $fields = ConditionalGroups::fields(self::DATA, $load);
        self::assertSame([self::CHOICE, $list], array_slice($fields, 0, 2));
        self::assertSame($map['conditional_logic'], $fields[2]['conditional_logic']);
        self::assertSame(['class' => 'custom', 'data-cloakwp-deferred-group' => '1'], $fields[2]['wrapper']);
        self::assertSame([], $fields[2]['sub_fields']);
        self::assertSame([], $fields[3]['value']);
        self::assertSame([$map, $zoom], ConditionalGroups::fields(self::DATA, $load, ['field_zoom', 'field_pins']));
        foreach ([['field_rows'], ['field_mode'], ['field_pins', 'other'], ['field_pins', 'field_pins']] as $keys) {
            self::assertSame([], ConditionalGroups::fields(self::DATA, $load, $keys));
        }
    }

    public function testMissingOrUnrecognizedValuesAndCompoundRulesRemainNative(): void
    {
        $group = $this->group('pins', 'map');
        $load = fn() => [self::CHOICE, $group];
        foreach ([[], ['display' => 'list'], ['field_mode' => 'list'],
            ['display' => 'unknown'] + self::DATA, ['display' => ['list']] + self::DATA] as $data) {
            self::assertSame($load(), ConditionalGroups::fields($data, $load));
        }
        $rule = $group['conditional_logic'][0][0];
        foreach ([[[$rule, $rule]], [[$rule], [$rule]], [[['operator' => '!='] + $rule]],
            [[['field' => 'unrelated'] + $rule]], [[['value' => 'other'] + $rule]]] as $logic) {
            $fields = [self::CHOICE, ['conditional_logic' => $logic] + $group];
            self::assertSame($fields, ConditionalGroups::fields(self::DATA, fn() => $fields));
        }
    }

    public function testSingleSelectAndRadioWorkWithoutProjectSpecificNames(): void
    {
        foreach (['select', 'radio'] as $type) {
            $choice = ['type' => $type] + self::CHOICE;
            $group = $this->group('pins', 'map');
            $fields = ConditionalGroups::fields(self::DATA, fn() => [$choice, $group]);
            self::assertSame([], $fields[1]['sub_fields']);
            $multiple = [['multiple' => true] + $choice, $group];
            self::assertSame($multiple, ConditionalGroups::fields(self::DATA, fn() => $multiple));
        }
    }
}
