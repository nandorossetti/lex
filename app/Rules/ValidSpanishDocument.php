<?php

namespace App\Rules;

use App\Enums\ClientDocumentType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Regla de validación de documentos identificativos españoles.
 *
 * - DNI: 8 dígitos + letra de control (tabla TRWAGMYFPDXBNJZSQVHLCKE).
 * - NIE: prefijo X|Y|Z + 7 dígitos + letra de control (X→0, Y→1, Z→2 + tabla DNI).
 * - NIF: se trata como DNI a efectos del control.
 * - CIF: letra organización + 7 dígitos + control (algoritmo CIF: pares + impares duplicados).
 * - Pasaporte y "otro": no se valida formato; la unicidad y obligatoriedad las
 *   gestionan otras reglas.
 *
 * La regla NO impone obligatoriedad: cadena vacía o null pasan (responsabilidad
 * de la regla `required`).
 */
class ValidSpanishDocument implements ValidationRule
{
    private const DNI_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

    public function __construct(private readonly ?string $documentType) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            // Obligatoriedad la decide `required`. Esta regla solo valida formato.
            return;
        }

        $type = $this->documentType !== null
            ? ClientDocumentType::tryFrom(strtolower($this->documentType))
            : null;

        if ($type === null) {
            // Tipo desconocido o no informado: no aplicamos validación de formato.
            return;
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', $value) ?? '');

        $isValid = match ($type) {
            ClientDocumentType::Dni, ClientDocumentType::Nif => $this->isValidDni($normalized),
            ClientDocumentType::Nie => $this->isValidNie($normalized),
            ClientDocumentType::Cif => $this->isValidCif($normalized),
            ClientDocumentType::Pasaporte, ClientDocumentType::Otro => true,
        };

        if (! $isValid) {
            $fail($this->messageFor($type));
        }
    }

    private function isValidDni(string $value): bool
    {
        if (! preg_match('/^[0-9]{8}[A-Z]$/', $value)) {
            return false;
        }

        $number = (int) substr($value, 0, 8);
        $letter = substr($value, 8, 1);

        return self::DNI_LETTERS[$number % 23] === $letter;
    }

    private function isValidNie(string $value): bool
    {
        if (! preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $value)) {
            return false;
        }

        $prefix = $value[0];
        $digits = match ($prefix) {
            'X' => '0',
            'Y' => '1',
            'Z' => '2',
        };

        $number = (int) ($digits.substr($value, 1, 7));
        $letter = substr($value, 8, 1);

        return self::DNI_LETTERS[$number % 23] === $letter;
    }

    /**
     * Algoritmo oficial de validación de CIF.
     *
     * - Letra de organización + 7 dígitos + control (dígito o letra).
     * - Suma A: dígitos en posiciones pares (2,4,6) sumados directos.
     * - Suma B: dígitos en posiciones impares (1,3,5,7) duplicados; si el
     *   producto es ≥ 10 se suman sus dígitos.
     * - Total = A + B; control = (10 - (Total mod 10)) mod 10.
     * - Si la letra de organización es A,B,E,H el control debe ser dígito.
     *   Si es K,P,Q,S debe ser letra (JABCDEFGHI[d]).
     *   Para el resto (C,D,F,G,J,L,M,N,R,U,V,W) se acepta cualquiera de las dos.
     */
    private function isValidCif(string $value): bool
    {
        if (! preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}[0-9A-J]$/', $value)) {
            return false;
        }

        $orgLetter = $value[0];
        $digits = substr($value, 1, 7);
        $control = $value[8];

        $sumEven = 0;   // posiciones 2,4,6 (índices 1,3,5 dentro del bloque de 7)
        $sumOdd = 0;    // posiciones 1,3,5,7 (índices 0,2,4,6)

        for ($i = 0; $i < 7; $i++) {
            $digit = (int) $digits[$i];
            if ($i % 2 === 0) {
                // Posiciones impares (1,3,5,7) — duplicar y sumar dígitos.
                $doubled = $digit * 2;
                $sumOdd += $doubled >= 10 ? (int) ($doubled / 10) + ($doubled % 10) : $doubled;
            } else {
                // Posiciones pares (2,4,6) — suma directa.
                $sumEven += $digit;
            }
        }

        $total = $sumEven + $sumOdd;
        $controlDigit = (10 - ($total % 10)) % 10;
        $controlLetter = 'JABCDEFGHI'[$controlDigit];

        $requiresLetter = in_array($orgLetter, ['K', 'P', 'Q', 'S', 'N', 'W'], true);
        $requiresDigit = in_array($orgLetter, ['A', 'B', 'E', 'H'], true);

        if ($requiresLetter) {
            return $control === $controlLetter;
        }

        if ($requiresDigit) {
            return $control === (string) $controlDigit;
        }

        // Resto: aceptamos dígito o letra correctos.
        return $control === (string) $controlDigit || $control === $controlLetter;
    }

    private function messageFor(ClientDocumentType $type): string
    {
        return match ($type) {
            ClientDocumentType::Dni => 'El DNI introducido no tiene una letra de control válida.',
            ClientDocumentType::Nif => 'El NIF introducido no tiene una letra de control válida.',
            ClientDocumentType::Nie => 'El NIE introducido no tiene una letra de control válida.',
            ClientDocumentType::Cif => 'El CIF introducido no tiene un dígito de control válido.',
            default => 'El documento introducido no es válido.',
        };
    }
}
