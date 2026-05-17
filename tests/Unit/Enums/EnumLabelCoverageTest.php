<?php

namespace Tests\Unit\Enums;

use BackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cobertura transversal de los enums string del dominio.
 *
 * Recorre TODOS los `cases()` de cada enum y exige que:
 *  - `label()` devuelva una cadena no vacía (match exhaustivo cubierto).
 *  - `values()` (cuando exista) liste exactamente los `value` de los casos.
 *
 * Así garantizamos que ningún caso queda sin rama en los `match` de label/color
 * y que `values()` no se desincroniza al añadir un caso nuevo.
 */
class EnumLabelCoverageTest extends TestCase
{
    /** @return array<int, array{0:class-string}> */
    public static function enumProvider(): array
    {
        $dir = dirname(__DIR__, 3).'/app/Enums';
        $cases = [];

        foreach (glob($dir.'/*.php') as $file) {
            $class = 'App\\Enums\\'.basename($file, '.php');
            if (! enum_exists($class)) {
                continue;
            }
            $cases[basename($file, '.php')] = [$class];
        }

        return $cases;
    }

    /**
     * @param  class-string  $enum
     */
    #[DataProvider('enumProvider')]
    public function test_every_case_has_a_non_empty_label(string $enum): void
    {
        $cases = $enum::cases();
        self::assertNotEmpty($cases, "$enum should declare at least one case");

        foreach ($cases as $case) {
            self::assertTrue(
                method_exists($case, 'label'),
                "$enum::{$case->name} must expose a label() method"
            );

            $label = $case->label();
            self::assertIsString($label, "$enum::{$case->name}->label() must be a string");
            self::assertNotSame('', trim($label), "$enum::{$case->name}->label() must not be empty");
        }
    }

    /**
     * @param  class-string  $enum
     */
    #[DataProvider('enumProvider')]
    public function test_values_helper_matches_case_values_when_present(string $enum): void
    {
        if (! method_exists($enum, 'values')) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $expected = array_map(
            static fn (BackedEnum $c) => $c->value,
            $enum::cases()
        );

        self::assertSame($expected, $enum::values());
    }

    /**
     * @param  class-string  $enum
     */
    #[DataProvider('enumProvider')]
    public function test_optional_presentation_methods_return_strings(string $enum): void
    {
        $touched = false;

        foreach ($enum::cases() as $case) {
            foreach (['color', 'icon', 'description', 'badgeVariant'] as $method) {
                if (method_exists($case, $method)) {
                    $touched = true;
                    $value = $case->{$method}();
                    self::assertIsString(
                        $value,
                        "$enum::{$case->name}->$method() must return a string"
                    );
                }
            }
        }

        if (! $touched) {
            $this->expectNotToPerformAssertions();
        }
    }
}
