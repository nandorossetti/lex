<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskPriority;
use App\Enums\UserRole;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Al asignar una tarea, el destinatario recibe una notificación database.
 * Si la tarea trae `due_at`, también se generan reminders.
 */
class TaskAssigneeReceivesNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_assignee_gets_notification_and_reminders(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $this->actingAs($admin)
            ->post(route('tasks.store'), [
                'title' => 'Redactar dictamen',
                'assigned_to' => $abogado->id,
                'priority' => TaskPriority::Alta->value,
                'due_at' => now()->addDays(5)->toIso8601String(),
            ])
            ->assertRedirect();

        Notification::assertSentTo($abogado, TaskAssignedNotification::class);

        $task = Task::query()->where('title', 'Redactar dictamen')->firstOrFail();

        // Si due_at viene, se generan reminders por la default_days_before.
        $reminderCount = Reminder::query()
            ->where('remindable_type', Task::class)
            ->where('remindable_id', $task->id)
            ->count();

        self::assertGreaterThan(0, $reminderCount,
            'Tarea con due_at debe generar reminders');
    }
}
