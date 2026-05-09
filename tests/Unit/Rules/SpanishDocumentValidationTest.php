<?php

namespace Tests\Unit\Rules;

use App\Rules\ValidSpanishDocument;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Tests unitarios de la regla App\Rules\ValidSpanishDocument.
 *
 * Asume firma `new ValidSpanishDocument(string $documentType)` donde
 * $documentType es el tipo declarado del cliente (dni|nie|cif|nif|pasaporte|otro).
 *
 * Los DNI/NIE/CIF aquí son SINTÉTICOS, generados con el algoritmo oficial
 * de letra/dígito de control. No corresponden a personas reales.
 */
class SpanishDocumentValidationTest extends TestCase
{
    private function validate(string $documentType, string $value): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make(
            ['doc' => $value],
            ['doc' => [new ValidSpanishDocument($documentType)]]
        );
    }

    public function test_dni_with_correct_control_letter_passes(): void
    {
        // 12345678 mod 23 = 14 → letra "Z" en TRWAGMYFPDXBNJZSQVHLCKE.
        $validator = $this->validate('dni', '12345678Z');

        self::assertFalse($validator->fails(), 'DNI 12345678Z debería ser válido');
    }

    public function test_dni_with_wrong_control_letter_fails_with_spanish_message(): void
    {
        $validator = $this->validate('dni', '12345678A');

        self::assertTrue($validator->fails(), 'DNI 12345678A debería fallar');

        $message = $validator->errors()->first('doc');
        self::assertNotEmpty($message);
        // Mensaje en español: alguna palabra clave plausible.
        self::assertMatchesRegularExpression(
            '/(dni|documento|inválid|incorrect|control|letra)/iu',
            $message,
            "Mensaje debería estar en español: $message"
        );
    }

    public function test_nie_with_correct_control_letter_passes(): void
    {
        // X1234567 → 01234567 mod 23 = 19 → letra "L".
        $validator = $this->validate('nie', 'X1234567L');

        self::assertFalse($validator->fails(), 'NIE X1234567L debería ser válido');
    }

    public function test_nie_with_wrong_control_letter_fails(): void
    {
        $validator = $this->validate('nie', 'X1234567A');

        self::assertTrue($validator->fails(), 'NIE X1234567A debería fallar');
    }

    public function test_cif_with_correct_control_digit_passes(): void
    {
        // B + 12345674: el dígito 4 es el control correcto para "1234567" con letra B.
        $validator = $this->validate('cif', 'B12345674');

        self::assertFalse($validator->fails(), 'CIF B12345674 debería ser válido');
    }

    public function test_cif_with_wrong_control_digit_fails(): void
    {
        $validator = $this->validate('cif', 'B12345670');

        self::assertTrue($validator->fails(), 'CIF B12345670 debería fallar');
    }

    public function test_passport_skips_format_validation_and_passes(): void
    {
        // Pasaporte: la regla NO valida formato. Cualquier cadena no vacía pasa
        // (la unicidad/obligatoriedad la hacen otras reglas).
        $validator = $this->validate('pasaporte', 'AB1234XYZ');

        self::assertFalse($validator->fails(), 'Pasaporte arbitrario debería pasar la regla');
    }

    public function test_empty_document_passes_because_required_is_not_this_rules_responsibility(): void
    {
        // La obligatoriedad la maneja la regla `required`, no esta.
        $validator = $this->validate('dni', '');

        self::assertFalse(
            $validator->fails(),
            'La regla no debe rechazar cadenas vacías; eso es responsabilidad de `required`'
        );
    }
}
