<?php

namespace Database\Factories;

use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\ContactChannel;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Datos sintéticos de cliente para tests y seeders.
 *
 * No usar PII real: emails @example.com, teléfonos +34 600 000 0XX, etc.
 *
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition(): array
    {
        return [
            'type' => ClientType::PersonaFisica->value,
            'name' => fake()->firstName(),
            'surname' => fake()->lastName().' '.fake()->lastName(),
            'business_name' => null,
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => $this->generateDni(),
            'birth_date' => null,
            'nationality' => 'ES',
            'marital_status' => null,
            'profession' => null,
            'fiscal_address' => null,
            'notification_address' => null,
            'preferred_contact_channel' => ContactChannel::Email->value,
            'data_protection_notice_delivered_at' => null,
            'notes' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function personaFisica(): static
    {
        return $this->state(fn () => [
            'type' => ClientType::PersonaFisica->value,
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => $this->generateDni(),
            'name' => fake()->firstName(),
            'surname' => fake()->lastName().' '.fake()->lastName(),
            'business_name' => null,
        ]);
    }

    public function personaJuridica(): static
    {
        return $this->state(fn () => [
            'type' => ClientType::PersonaJuridica->value,
            'document_type' => ClientDocumentType::Cif->value,
            'document_number' => $this->generateCif(),
            'name' => null,
            'surname' => null,
            'business_name' => 'Bufete Sintético '.fake()->unique()->lexify('???').' SL',
        ]);
    }

    public function autonomo(): static
    {
        return $this->state(fn () => [
            'type' => ClientType::Autonomo->value,
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => $this->generateDni(),
            'name' => fake()->firstName(),
            'surname' => fake()->lastName(),
        ]);
    }

    public function withDocument(string $type, string $number): static
    {
        return $this->state(fn () => [
            'document_type' => $type,
            'document_number' => strtoupper($number),
        ]);
    }

    /**
     * Genera un DNI sintético con dígito de control válido (no real).
     */
    private function generateDni(): string
    {
        $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
        // Escogemos número alto sintético para que claramente NO sea real.
        $number = fake()->unique()->numberBetween(90_000_000, 99_999_999);
        $letter = $letters[$number % 23];

        return sprintf('%08d%s', $number, $letter);
    }

    /**
     * Genera un CIF sintético válido con letra de organización "B" (SRL).
     */
    private function generateCif(): string
    {
        $digits = str_pad((string) fake()->unique()->numberBetween(0, 9_999_999), 7, '0', STR_PAD_LEFT);

        $sumOdd = 0;
        $sumEven = 0;
        for ($i = 0; $i < 7; $i++) {
            $d = (int) $digits[$i];
            if ($i % 2 === 0) {
                $doubled = $d * 2;
                $sumOdd += $doubled >= 10 ? (int) ($doubled / 10) + ($doubled % 10) : $doubled;
            } else {
                $sumEven += $d;
            }
        }
        $controlDigit = (10 - (($sumOdd + $sumEven) % 10)) % 10;

        return 'B'.$digits.$controlDigit;
    }
}
