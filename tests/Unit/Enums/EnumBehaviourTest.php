<?php

namespace Tests\Unit\Enums;

use App\Enums\CaseStatus;
use App\Enums\ClientType;
use App\Enums\ConfidentialityLevel;
use App\Enums\LexnetMessageClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cobertura de los métodos NO triviales de los enums (ramas lógicas que el
 * recorrido genérico de labels no ejercita).
 */
class EnumBehaviourTest extends TestCase
{
    // ---------------------------------------------------------------
    // CaseStatus::canTransitionTo
    // ---------------------------------------------------------------

    public function test_archived_case_cannot_transition_to_other_states(): void
    {
        foreach (CaseStatus::cases() as $next) {
            $allowed = CaseStatus::Archivado->canTransitionTo($next);

            if ($next === CaseStatus::Archivado) {
                self::assertTrue($allowed, 'archivado → archivado debe permitirse');
            } else {
                self::assertFalse(
                    $allowed,
                    "archivado → {$next->value} debe estar prohibido"
                );
            }
        }
    }

    public function test_non_archived_states_allow_any_transition(): void
    {
        foreach (CaseStatus::cases() as $from) {
            if ($from === CaseStatus::Archivado) {
                continue;
            }

            foreach (CaseStatus::cases() as $to) {
                self::assertTrue(
                    $from->canTransitionTo($to),
                    "{$from->value} → {$to->value} debería permitirse"
                );
            }
        }
    }

    // ---------------------------------------------------------------
    // ConfidentialityLevel::level / isAtLeast
    // ---------------------------------------------------------------

    public function test_confidentiality_levels_are_strictly_ordered(): void
    {
        self::assertSame(0, ConfidentialityLevel::Normal->level());
        self::assertSame(1, ConfidentialityLevel::Confidencial->level());
        self::assertSame(2, ConfidentialityLevel::MuyConfidencial->level());
        self::assertSame(3, ConfidentialityLevel::EspecialmenteProtegido->level());
    }

    public function test_is_at_least_compares_levels_in_both_directions(): void
    {
        self::assertTrue(
            ConfidentialityLevel::EspecialmenteProtegido->isAtLeast(ConfidentialityLevel::MuyConfidencial)
        );
        self::assertTrue(
            ConfidentialityLevel::MuyConfidencial->isAtLeast(ConfidentialityLevel::MuyConfidencial)
        );
        self::assertFalse(
            ConfidentialityLevel::Confidencial->isAtLeast(ConfidentialityLevel::MuyConfidencial)
        );
        self::assertFalse(
            ConfidentialityLevel::Normal->isAtLeast(ConfidentialityLevel::Confidencial)
        );
    }

    // ---------------------------------------------------------------
    // ClientType::isIndividual
    // ---------------------------------------------------------------

    public function test_individual_client_types(): void
    {
        self::assertTrue(ClientType::PersonaFisica->isIndividual());
        self::assertTrue(ClientType::Autonomo->isIndividual());
    }

    public function test_non_individual_client_types(): void
    {
        self::assertFalse(ClientType::PersonaJuridica->isIndividual());
        self::assertFalse(ClientType::ComunidadPropietarios->isIndividual());
        self::assertFalse(ClientType::Administracion->isIndividual());
        self::assertFalse(ClientType::Otro->isIndividual());
    }

    // ---------------------------------------------------------------
    // LexnetMessageClass::fromRaw
    // ---------------------------------------------------------------

    /** @return array<string, array{0:?string,1:LexnetMessageClass}> */
    public static function rawClassProvider(): array
    {
        return [
            'null → otros' => [null, LexnetMessageClass::Otros],
            'empty → otros' => ['', LexnetMessageClass::Otros],
            'plain notificacion' => ['notificacion', LexnetMessageClass::Notificacion],
            'accented + upper' => ['NOTIFICACIÓN', LexnetMessageClass::Notificacion],
            'abbrev notif' => ['Notif.', LexnetMessageClass::Notificacion],
            'traslado plain' => ['Traslado', LexnetMessageClass::Traslado],
            // El normalizador descarta conectores: "Traslado de copias"
            // → ['traslado','copias'] → "trasladocopias".
            'traslado copias concat' => ['Traslado Copias', LexnetMessageClass::Traslado],
            'traslado de copias real' => ['Traslado de copias', LexnetMessageClass::Traslado],
            'citacion' => ['Citación', LexnetMessageClass::Citacion],
            'emplazamiento' => ['EMPLAZAMIENTO', LexnetMessageClass::Emplazamiento],
            'requerimiento' => ['Requerimiento', LexnetMessageClass::Requerimiento],
            'oficio' => ['Oficio', LexnetMessageClass::Oficio],
            'mandamiento' => ['Mandamiento', LexnetMessageClass::Mandamiento],
            'acuse plain' => ['Acuse', LexnetMessageClass::Acuse],
            'acuse recibo concat' => ['Acuse Recibo', LexnetMessageClass::Acuse],
            'acuse de recibo real' => ['Acuse de recibo', LexnetMessageClass::Acuse],
            'unknown → otros' => ['xyz-desconocido', LexnetMessageClass::Otros],
            'symbols only → otros' => ['--- 123 ---', LexnetMessageClass::Otros],
        ];
    }

    #[DataProvider('rawClassProvider')]
    public function test_lexnet_message_class_from_raw(?string $raw, LexnetMessageClass $expected): void
    {
        self::assertSame($expected, LexnetMessageClass::fromRaw($raw));
    }
}
