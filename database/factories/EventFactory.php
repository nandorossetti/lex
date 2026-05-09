<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    public function definition(): array
    {
        return [
            'case_id' => null,
            'user_id' => User::factory(),
            'created_by' => fn (array $attrs) => $attrs['user_id'] ?? User::factory()->create()->id,
            'type' => EventType::Reunion->value,
            'title' => fake()->sentence(4),
            'description' => null,
            'starts_at' => now()->addDays(7),
            'ends_at' => null,
            'location' => null,
            'meeting_url' => null,
            'status' => EventStatus::Programado->value,
            'reminder_policy' => null,
        ];
    }

    public function trial(): static
    {
        return $this->state(fn () => [
            'type' => EventType::Juicio->value,
        ]);
    }
}
