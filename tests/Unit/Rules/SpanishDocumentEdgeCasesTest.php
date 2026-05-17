<?php

namespace Tests\Unit\Rules;

use App\Rules\ValidSpanishDocument;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Casos borde de App\Rules\ValidSpanishDocument NO cubiertos por
 * SpanishDocumentValidationTest:
 *  - NIF (mismo control que DNI).
 *  - CIF con control LETRA (organización K/P/Q/S/N/W).
 *  - CIF con control DÍGITO (organización A/B/E/H).
 *  - CIF mal formado / longitud incorrecta.
 *  - Tipo desconocido o null → no se valida formato.
 *  - "otro" pasa siempre.
 *  - Normalización de espacios y minúsculas.
 *
 * Documentos sintéticos generados con los algoritmos oficiales.
 */
class SpanishDocumentEdgeCasesTest extends TestCase
{
    private function validate(?string $documentType, string $value): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make(
            ['doc' => $value],
            ['doc' => [new ValidSpanishDocument($documentType)]]
        );
    }

    public function test_nif_uses_dni_control_letter(): void
    {
        // 12345678 mod 23 = 14 → "Z".
        self::assertFalse($this->validate('nif', '12345678Z')->fails());
        self::assertTrue($this->validate('nif', '12345678B')->fails());
    }

    public function test_cif_with_letter_control_for_org_letter_p(): void
    {
        // P + 1234567: total = sumOdd(1,3,5,7 dup) + sumEven(2,4,6).
        // dígitos 1234567: pos impares 1,3,5,7 → 1*2=2, 3*2=6, 5*2=10→1+0=1, 7*2=14→1+4=5 ⇒ 14
        // pos pares 2,4,6 → 2+4+6 = 12 ⇒ total 26 ⇒ control = (10 - 6) % 10 = 4 ⇒ letra "JABCDEFGHI"[4] = "D".
        self::assertFalse(
            $this->validate('cif', 'P1234567D')->fails(),
            'CIF P1234567D debería ser válido (control letra)'
        );
        self::assertTrue(
            $this->validate('cif', 'P1234567A')->fails(),
            'CIF con letra de control errónea debe fallar'
        );
        // Para org. que exige letra, un dígito correcto NO basta.
        self::assertTrue(
            $this->validate('cif', 'P12345674')->fails(),
            'Org. P exige letra: el dígito de control no se acepta'
        );
    }

    public function test_cif_with_digit_control_for_org_letter_a(): void
    {
        // A + 1234567 → control dígito 4 (mismo cálculo que arriba).
        self::assertFalse($this->validate('cif', 'A12345674')->fails());
        self::assertTrue($this->validate('cif', 'A1234567D')->fails());
    }

    public function test_cif_with_invalid_format_fails(): void
    {
        self::assertTrue($this->validate('cif', 'B123')->fails());
        self::assertTrue($this->validate('cif', 'ZZZZZZZZZ')->fails());
        self::assertTrue($this->validate('cif', '123456789')->fails());
    }

    public function test_unknown_document_type_skips_validation(): void
    {
        self::assertFalse(
            $this->validate('inventado', 'cualquier-cosa')->fails(),
            'Tipo desconocido → no se valida formato'
        );
    }

    public function test_null_document_type_skips_validation(): void
    {
        self::assertFalse($this->validate(null, '99999999X')->fails());
    }

    public function test_otro_type_always_passes(): void
    {
        self::assertFalse($this->validate('otro', 'X-RARO-123')->fails());
    }

    public function test_lowercase_and_spaces_are_normalized_before_validation(): void
    {
        // "  12345678z " → 12345678Z válido.
        self::assertFalse($this->validate('dni', '  12345678z ')->fails());
    }

    public function test_dni_with_wrong_length_fails(): void
    {
        self::assertTrue($this->validate('dni', '1234567Z')->fails());
        self::assertTrue($this->validate('dni', '123456789Z')->fails());
    }

    public function test_nie_prefix_z_resolves_to_two(): void
    {
        // Z + 1234567 → "2" + "1234567" = 21234567 mod 23 = 1 → "R" en tabla DNI.
        // (índice 1 de TRWAGMYFPDXBNJZSQVHLCKE = "R")
        self::assertFalse(
            $this->validate('nie', 'Z1234567R')->fails(),
            'NIE con prefijo Z debe resolver dígito 2'
        );
        self::assertTrue(
            $this->validate('nie', 'Z1234567A')->fails(),
            'NIE Z con letra de control errónea debe fallar'
        );
    }
}
