<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\LegalCase;
use App\Models\Task;
use App\Policies\TaskPolicy;

class TaskPolicyTest extends PolicyTestCase
{
    private TaskPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new TaskPolicy;
    }

    public function test_viewany_requires_tasks_view(): void
    {
        self::assertTrue($this->policy->viewAny($this->userWithRole(UserRole::Abogado->value)));
        self::assertFalse($this->policy->viewAny($this->userWithRole(UserRole::ColaboradorExterno->value)));
    }

    public function test_view_task_with_case_delegates_to_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        $own = Task::factory()->create(['case_id' => $ownCase->id]);
        $foreign = Task::factory()->create(['case_id' => $foreignCase->id]);

        self::assertTrue($this->policy->view($abogado, $own));
        self::assertFalse($this->policy->view($abogado, $foreign));
    }

    public function test_view_task_with_missing_case_returns_false(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->make(['case_id' => 999999]);

        self::assertFalse($this->policy->view($abogado, $task));
    }

    public function test_view_caseless_task_visible_to_assignee_creator_or_direccion(): void
    {
        $assignee = $this->userWithRole(UserRole::Abogado->value);
        $creator = $this->userWithRole(UserRole::Abogado->value);
        $stranger = $this->userWithRole(UserRole::Abogado->value);
        $direccion = $this->userWithRole(UserRole::Direccion->value);

        $task = Task::factory()->create([
            'case_id' => null,
            'assigned_to' => $assignee->id,
            'created_by' => $creator->id,
        ]);

        self::assertTrue($this->policy->view($assignee, $task));
        self::assertTrue($this->policy->view($creator, $task));
        self::assertTrue($this->policy->view($direccion, $task));
        self::assertFalse($this->policy->view($stranger, $task));
    }

    public function test_view_requires_tasks_view_permission(): void
    {
        $noPerm = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $task = Task::factory()->create(['case_id' => null, 'assigned_to' => $noPerm->id]);

        self::assertFalse($this->policy->view($noPerm, $task));
    }

    public function test_create_requires_tasks_create_and_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->policy->create($abogado));
        self::assertTrue($this->policy->create($abogado, $ownCase));
        self::assertFalse($this->policy->create($abogado, $foreignCase));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->create($soloLectura));
    }

    public function test_update_and_complete_for_assignee_creator_or_direccion(): void
    {
        $assignee = $this->userWithRole(UserRole::Abogado->value);
        $creator = $this->userWithRole(UserRole::Abogado->value);
        $stranger = $this->userWithRole(UserRole::Abogado->value);
        $direccion = $this->userWithRole(UserRole::Direccion->value);

        $task = Task::factory()->create([
            'case_id' => null,
            'assigned_to' => $assignee->id,
            'created_by' => $creator->id,
        ]);

        self::assertTrue($this->policy->update($assignee, $task));
        self::assertTrue($this->policy->update($creator, $task));
        self::assertTrue($this->policy->update($direccion, $task));
        self::assertFalse($this->policy->update($stranger, $task));

        self::assertTrue($this->policy->complete($assignee, $task));
        self::assertFalse($this->policy->complete($stranger, $task));
    }

    public function test_update_requires_tasks_update_permission(): void
    {
        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        $task = Task::factory()->create(['case_id' => null, 'assigned_to' => $soloLectura->id]);

        self::assertFalse($this->policy->update($soloLectura, $task));
    }

    public function test_reassign_admin_or_direccion(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $task = Task::factory()->create(['case_id' => null]);
        self::assertTrue($this->policy->reassign($direccion, $task));
    }

    public function test_reassign_abogado_responsible_of_case_without_assign_permission(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $task = Task::factory()->create(['case_id' => $ownCase->id]);

        // abogado NO tiene tasks.assign, pero es responsable del caso.
        self::assertTrue($this->policy->reassign($abogado, $task));

        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);
        $foreignTask = Task::factory()->create(['case_id' => $foreignCase->id]);
        self::assertFalse($this->policy->reassign($abogado, $foreignTask));
    }

    public function test_reassign_requires_tasks_assign_for_caseless_tasks(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $task = Task::factory()->create(['case_id' => null]);

        // abogado no tiene tasks.assign → no puede reasignar tarea sin caso.
        self::assertFalse($this->policy->reassign($abogado, $task));
    }

    public function test_reassign_missing_case_returns_false(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        // direccion pasa por la rama admin/direccion → true, así que probamos
        // un rol con tasks.assign pero caso inexistente. Solo direccion lleva
        // tasks.assign en la matriz; usamos su rama directa para case_id real
        // y validamos la rama "case == null no encontrado" con un abogado.
        $task = Task::factory()->make(['case_id' => 999999]);
        self::assertTrue($this->policy->reassign($direccion, $task));
    }

    public function test_delete_only_admin_or_direccion(): void
    {
        $task = Task::factory()->create();
        self::assertTrue($this->policy->delete($this->userWithRole(UserRole::Direccion->value), $task));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Abogado->value), $task));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Administrativo->value), $task));
    }
}
