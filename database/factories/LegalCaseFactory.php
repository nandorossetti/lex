<?php

namespace Database\Factories;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Models\Client;
use App\Models\LegalCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Datos sintéticos de expediente para tests y seeders.
 *
 * Nota: la factory genera un `number` con prefijo `FCT-` seguido de un
 * incremento atómico estático para evitar colisiones con la secuencia real
 * (`case_number_sequences`). Los tests que verifican el formato definitivo
 * `YYYY-NNNN` usan el endpoint o la Action `CreateCase`, no la factory.
 *
 * @extends Factory<LegalCase>
 */
class LegalCaseFactory extends Factory
{
    protected $model = LegalCase::class;

    /** Counter atómico por proceso para no chocar con `cases.number` UNIQUE. */
    private static int $counter = 0;

    public function definition(): array
    {
        self::$counter++;
        $year = (int) now()->format('Y');
        $number = sprintf('FCT-%d-%05d', $year, self::$counter);

        return [
            'number' => $number,
            'legacy_number' => null,
            'client_id' => Client::factory(),
            'responsible_user_id' => null,
            'title' => fake()->sentence(4),
            'subject' => null,
            'description' => null,
            'legal_area' => LegalArea::Civil->value,
            'status' => CaseStatus::Abierto->value,
            'priority' => CasePriority::Normal->value,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'opened_at' => now()->toDateString(),
            'closed_at' => null,
            'archived_at' => null,
            'migration_review_status' => null,
            'notes' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }
}
