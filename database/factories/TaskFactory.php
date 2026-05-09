<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    public function definition(): array
    {
        return [
            'case_id' => null,
            'assigned_to' => User::factory(),
            'created_by' => fn (array $attrs) => $attrs['assigned_to'] ?? User::factory()->create()->id,
            'title' => fake()->sentence(5),
            'description' => null,
            'priority' => TaskPriority::Normal->value,
            'status' => TaskStatus::Pendiente->value,
            'due_at' => now()->addDays(3),
            'completed_at' => null,
            'checklist' => null,
        ];
    }

    public function urgent(): static
    {
        return $this->state(fn () => [
            'priority' => TaskPriority::Urgente->value,
        ]);
    }
}
