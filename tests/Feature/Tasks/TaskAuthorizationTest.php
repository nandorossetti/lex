<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Matriz de autorización de tareas (Fase 6).
 *
 * roleMatrix relevante:
 *   admin                — todo (Gate::before)
 *   direccion            — view/create/update/assign (delete vía gate global)
 *   abogado              — view/create/update (no assign)
 *   administrativo       — view/create/update (no assign)
 *   contabilidad         — sin permisos tasks.* → 403
 *   colaborador_externo  — sin permisos tasks.* → 403
 *   solo_lectura         — solo view → 403 al crear/editar/completar/reasignar
 */
class TaskAuthorizationTest extends TestCase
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

    private function caseFor(?User $responsible = null): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible?->id,
        ]);
    }

    private function payload(?LegalCase $case = null, ?User $assignee = null): array
    {
        return [
            'case_id' => $case?->id,
            'assigned_to' => ($assignee ?? User::factory()->create())->id,
            'title' => 'Preparar contestación',
            'priority' => TaskPriority::Normal->value,
            'due_at' => now()->addDays(2)->toIso8601String(),
        ];
    }

    public function test_solo_lectura_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::SoloLectura->value);
        $case = $this->caseFor($u);

        $this->actingAs($u)
            ->post(route('tasks.store'), $this->payload($case, $u))
            ->assertForbidden();
    }

    public function test_contabilidad_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::Contabilidad->value);

        $this->actingAs($u)
            ->post(route('tasks.store'), $this->payload(assignee: $u))
            ->assertForbidden();
    }

    public function test_colaborador_externo_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $this->actingAs($u)
            ->post(route('tasks.store'), $this->payload(assignee: $u))
            ->assertForbidden();
    }

    public function test_admin_can_create(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->post(route('tasks.store'), $this->payload(assignee: $admin))
            ->assertRedirect();

        self::assertDatabaseHas('tasks', ['title' => 'Preparar contestación']);
    }

    public function test_abogado_responsible_can_create(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $this->actingAs($abogado)
            ->post(route('tasks.store'), $this->payload($case, $abogado))
            ->assertRedirect();
    }

    public function test_administrativo_can_create(): void
    {
        $u = $this->userWithRole(UserRole::Administrativo->value);

        $this->actingAs($u)
            ->post(route('tasks.store'), $this->payload(assignee: $u))
            ->assertRedirect();
    }

    public function test_assignee_can_update_status(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
            'status' => TaskStatus::Pendiente->value,
        ]);

        $this->actingAs($abogado)
            ->put(route('tasks.update', $task), [
                'status' => TaskStatus::EnCurso->value,
            ])
            ->assertRedirect();

        self::assertSame(TaskStatus::EnCurso->value, $task->fresh()->status->value);
    }

    public function test_non_assignee_abogado_cannot_update_status(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->put(route('tasks.update', $task), [
                'status' => TaskStatus::EnCurso->value,
            ])
            ->assertForbidden();
    }

    public function test_direccion_can_update_any_task(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create([
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($direccion)
            ->put(route('tasks.update', $task), [
                'status' => TaskStatus::Completada->value,
            ])
            ->assertRedirect();
    }

    public function test_abogado_responsible_can_reassign_within_case(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $newAssignee = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);
        $task = Task::factory()->create([
            'case_id' => $case->id,
            'assigned_to' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertRedirect();

        self::assertSame($newAssignee->id, (int) $task->fresh()->assigned_to);
    }

    public function test_abogado_not_responsible_cannot_reassign(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($other);
        $task = Task::factory()->create([
            'case_id' => $case->id,
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $abogado->id,
            ])
            ->assertForbidden();
    }

    public function test_administrativo_cannot_reassign(): void
    {
        $u = $this->userWithRole(UserRole::Administrativo->value);
        $other = User::factory()->create();
        $task = Task::factory()->create([
            'assigned_to' => $u->id,
            'created_by' => $u->id,
        ]);

        $this->actingAs($u)
            ->post(route('tasks.reassign', $task), [
                'assigned_to' => $other->id,
            ])
            ->assertForbidden();
    }
}
