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
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Listado de tareas (Fase 6) — filtros en servidor y scoping contextual.
 *
 * Reglas cubiertas:
 *  - admin/dirección ven todas las tareas.
 *  - abogado/administrativo solo ven tareas asignadas, creadas o de casos
 *    cuyos sea responsable (no debe filtrar tareas ajenas).
 *  - Filtros: status, priority, assigned_to.
 *  - Sin permiso tasks.view → 403 (middleware can:tasks.view).
 */
class TaskIndexFiltersTest extends TestCase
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

    public function test_index_requires_view_permission(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $this->actingAs($u)
            ->get(route('tasks.index'))
            ->assertForbidden();
    }

    public function test_admin_sees_all_tasks(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $other = $this->userWithRole(UserRole::Abogado->value);

        Task::factory()->count(3)->create([
            'assigned_to' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($admin)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('tasks/index')
                ->where('tasks.meta.total', 3));
    }

    public function test_abogado_only_sees_own_or_responsible_tasks(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $stranger = $this->userWithRole(UserRole::Abogado->value);

        // Tarea asignada al abogado.
        Task::factory()->create(['assigned_to' => $abogado->id, 'created_by' => $abogado->id]);
        // Tarea de un caso del que es responsable (asignada a otro).
        $myCase = $this->caseFor($abogado);
        Task::factory()->create(['case_id' => $myCase->id, 'assigned_to' => $stranger->id, 'created_by' => $stranger->id]);
        // Tarea totalmente ajena: NO debe verse.
        Task::factory()->create(['assigned_to' => $stranger->id, 'created_by' => $stranger->id]);

        $this->actingAs($abogado)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('tasks.meta.total', 2));
    }

    public function test_filter_by_status(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        Task::factory()->create(['status' => TaskStatus::Pendiente->value]);
        Task::factory()->create(['status' => TaskStatus::Completada->value]);

        $this->actingAs($admin)
            ->get(route('tasks.index', ['status' => TaskStatus::Completada->value]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('tasks.meta.total', 1)
                ->where('filters.status', TaskStatus::Completada->value));
    }

    public function test_filter_by_priority_and_assigned_to(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $target = User::factory()->create();

        Task::factory()->urgent()->create(['assigned_to' => $target->id]);
        Task::factory()->create([
            'priority' => TaskPriority::Normal->value,
            'assigned_to' => User::factory()->create()->id,
        ]);

        $this->actingAs($admin)
            ->get(route('tasks.index', [
                'priority' => TaskPriority::Urgente->value,
                'assigned_to' => (string) $target->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('tasks.meta.total', 1)
                ->where('filters.priority', TaskPriority::Urgente->value)
                ->where('filters.assigned_to', (string) $target->id));
    }
}
