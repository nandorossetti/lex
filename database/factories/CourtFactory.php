<?php

namespace Database\Factories;

use App\Enums\Jurisdiction;
use App\Models\Court;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Court>
 */
class CourtFactory extends Factory
{
    protected $model = Court::class;

    private static int $counter = 0;

    public function definition(): array
    {
        self::$counter++;

        return [
            'name' => sprintf('Juzgado de Prueba nº %d', self::$counter),
            'type' => 'juzgado_instancia',
            'jurisdiction' => Jurisdiction::Civil->value,
            'city' => 'Sevilla',
            'judicial_district' => 'Sevilla',
            'address' => null,
            'phone' => null,
            'email' => null,
            'notes' => null,
        ];
    }
}
