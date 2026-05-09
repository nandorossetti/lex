<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * POST /tareas/{task}/completar:
 *  - Cambia status=completada y completed_at=now().
 *  - Genera audit log `task.completed` (no se solapa con task.updated).
 */
class TaskCompletionAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_complete_route_sets_status_and_completed_at_and_audits(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $task = Task::factory()->create([
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
            'status' => TaskStatus::EnCurso->value,
            'completed_at' => null,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.complete', $task))
            ->assertRedirect();

        $task->refresh();
        self::assertSame(TaskStatus::Completada->value, $task->status->value);
        self::assertNotNull($task->completed_at);

        // Auditoría explícita task.completed (independiente de task.updated).
        self::assertTrue(
            AuditLog::query()
                ->where('action', 'task.completed')
                ->where('entity_type', Task::class)
                ->where('entity_id', $task->id)
                ->where('user_id', $abogado->id)
                ->exists(),
            'Esperaba audit_logs con action=task.completed para la tarea'
        );
    }
}
