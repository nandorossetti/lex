<?php

namespace Database\Factories;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reminder>
 */
class ReminderFactory extends Factory
{
    protected $model = Reminder::class;

    public function definition(): array
    {
        return [
            'remindable_type' => Event::class,
            'remindable_id' => Event::factory(),
            'user_id' => User::factory(),
            'fires_at' => now()->addDay(),
            'status' => ReminderStatus::Pending->value,
            'channel' => ReminderChannel::Database->value,
            'payload' => null,
            'sent_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn () => [
            'status' => ReminderStatus::Sent->value,
            'sent_at' => now(),
        ]);
    }

    public function due(): static
    {
        return $this->state(fn () => [
            'fires_at' => now()->subMinutes(5),
            'status' => ReminderStatus::Pending->value,
        ]);
    }
}
