<?php

namespace Tests\Feature\Tasks;

use App\Enums\ReminderStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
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
 * Cobertura de CompleteController / UpdateController / ReassignController y
 * sus FormRequest. Complementa TaskAuthorizationTest (matriz de roles) con
 * efectos colaterales: limpieza de reminders, notificación al nuevo asignado,
 * redirección a caso vs listado, validación y autorización del request.
 */
class TaskControllersCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    public function test_complete_marks_completed_and_purges_pending_reminders(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
            'status' => TaskStatus::EnCurso->value,
            'due_at' => now()->addDays(3),
        ]);

        $pending = Reminder::factory()->create([
            'remindable_type' => Task::class,
            'remindable_id' => $task->id,
            'user_id' => $abogado->id,
            'fires_at' => now()->addDay(),
            'status' => ReminderStatus::Pending->value,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.complete', $task))
            ->assertRedirect(route('tasks.index'));

        $fresh = $task->fresh();
        self::assertSame(TaskStatus::Completada->value, $fresh->status->value);
        self::assertNotNull($fresh->completed_at);
        self::assertDatabaseMissing('reminders', ['id' => $pending->id]);
        self::assertDatabaseHas('audit_logs', ['action' => 'task.completed']);
    }

    public function test_complete_redirects_to_case_when_task_has_case(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $abogado->id,
        ]);
        $task = Task::factory()->create([
            'case_id' => $case->id,
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.complete', $task))
            ->assertRedirect(route('cases.show', $case->id));
    }

    public function test_complete_request_denies_non_assignee(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.complete', $task))
            ->assertForbidden();
    }

    public function test_update_changes_attributes_and_resyncs_reminders(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
            'due_at' => now()->addDays(10),
        ]);

        $this->actingAs($abogado)
            ->put(route('tasks.update', $task), [
                'title' => 'Revisar prueba documental',
                'priority' => TaskPriority::Urgente->value,
                'due_at' => now()->addDays(20)->toIso8601String(),
            ])
            ->assertRedirect(route('tasks.index'));

        $fresh = $task->fresh();
        self::assertSame('Revisar prueba documental', $fresh->title);
        self::assertSame(TaskPriority::Urgente->value, $fresh->priority->value);
        self::assertGreaterThan(0, Reminder::query()
            ->where('remindable_type', Task::class)
            ->where('remindable_id', $task->id)
            ->count());
    }

    public function test_update_validation_rejects_invalid_status(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->from(route('tasks.index'))
            ->put(route('tasks.update', $task), [
                'status' => 'inexistente',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_reassign_notifies_new_assignee_and_audits(): void
    {
        Notification::fake();

        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $oldAssignee = $this->userWithRole(UserRole::Abogado->value);
        $newAssignee = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $oldAssignee->id,
            'created_by' => $oldAssignee->id,
            'due_at' => now()->addDays(4),
        ]);

        $this->actingAs($direccion)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertRedirect(route('tasks.index'));

        self::assertSame($newAssignee->id, (int) $task->fresh()->assigned_to);
        Notification::assertSentTo($newAssignee, TaskAssignedNotification::class);
        self::assertDatabaseHas('audit_logs', ['action' => 'task.reassigned']);
    }

    public function test_reassign_validation_requires_existing_user(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $task = Task::factory()->create();

        $this->actingAs($direccion)
            ->from(route('tasks.index'))
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => 999999,
            ])
            ->assertSessionHasErrors('assigned_to');
    }

    public function test_reassign_to_same_user_is_noop(): void
    {
        Notification::fake();

        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $assignee = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $assignee->id,
            'created_by' => $assignee->id,
        ]);

        $this->actingAs($direccion)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $assignee->id,
            ])
            ->assertRedirect();

        Notification::assertNothingSent();
        self::assertSame($assignee->id, (int) $task->fresh()->assigned_to);
    }

    public function test_reassign_request_denies_administrativo(): void
    {
        $administrativo = $this->userWithRole(UserRole::Administrativo->value);
        $other = User::factory()->create();
        $task = Task::factory()->create([
            'assigned_to' => $administrativo->id,
            'created_by' => $administrativo->id,
        ]);

        $this->actingAs($administrativo)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $other->id,
            ])
            ->assertForbidden();
    }

    public function test_update_request_denies_unrelated_abogado(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->put(route('tasks.update', $task), ['title' => 'x'])
            ->assertForbidden();
    }

    public function test_reassign_clears_old_reminders_before_new_sync(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $oldAssignee = $this->userWithRole(UserRole::Abogado->value);
        $newAssignee = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $oldAssignee->id,
            'created_by' => $oldAssignee->id,
            'due_at' => now()->addDays(8),
        ]);

        Reminder::factory()->create([
            'remindable_type' => Task::class,
            'remindable_id' => $task->id,
            'user_id' => $oldAssignee->id,
            'fires_at' => now()->addDay(),
            'status' => ReminderStatus::Pending->value,
        ]);

        $this->actingAs($direccion)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertRedirect();

        // Tras reasignar, los reminders pertenecen al nuevo asignado.
        $reminders = Reminder::query()
            ->where('remindable_type', Task::class)
            ->where('remindable_id', $task->id)
            ->get();

        self::assertGreaterThan(0, $reminders->count());
        self::assertSame([$newAssignee->id], $reminders->pluck('user_id')->unique()->values()->all());
    }
}
