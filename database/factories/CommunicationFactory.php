<?php

namespace Database\Factories;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Communication>
 */
class CommunicationFactory extends Factory
{
    protected $model = Communication::class;

    public function definition(): array
    {
        return [
            'case_id' => LegalCase::factory(),
            'user_id' => User::factory(),
            'contact_id' => null,
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            'occurred_at' => now()->subHour(),
            'subject' => fake()->sentence(4),
            'summary' => fake()->paragraph(),
            'next_action' => null,
            'visibility' => CommunicationVisibility::Interna->value,
        ];
    }

    public function confidential(): static
    {
        return $this->state(fn () => [
            'visibility' => CommunicationVisibility::Confidencial->value,
        ]);
    }

    public function internal(): static
    {
        return $this->state(fn () => [
            'visibility' => CommunicationVisibility::Interna->value,
        ]);
    }

    public function clientFacing(): static
    {
        return $this->state(fn () => [
            'visibility' => CommunicationVisibility::Cliente->value,
        ]);
    }
}
