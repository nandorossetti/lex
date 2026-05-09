<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientContact>
 */
class ClientContactFactory extends Factory
{
    protected $model = ClientContact::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'role' => null,
            'phone' => '+34 600 000 0'.fake()->numberBetween(10, 99),
            'email' => fake()->unique()->safeEmail(),
            'fax' => null,
            'address' => null,
            'company' => null,
            'is_primary' => false,
            'notes' => null,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn () => ['is_primary' => true]);
    }
}
