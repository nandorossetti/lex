<?php

namespace Tests\Feature\Communications;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Matriz de autorización de comunicaciones (CLAUDE.md sec. 10 + RolesAndPermissionsSeeder).
 *
 * roleMatrix relevante:
 *   admin                — todo (Gate::before)
 *   direccion            — view/create/update/delete
 *   abogado              — view/create/update (no delete)
 *   administrativo       — view/create/update (no delete)
 *   contabilidad         — sin permisos communications.* → 403
 *   colaborador_externo  — sin permisos communications.* → 403
 *   solo_lectura         — solo view → 403 al crear/editar/borrar
 */
class CommunicationAuthorizationTest extends TestCase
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

    private function payload(): array
    {
        return [
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            'occurred_at' => now()->subHour()->toIso8601String(),
            'subject' => 'Test',
        ];
    }

    public function test_solo_lectura_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::SoloLectura->value);
        $case = $this->caseFor($u);

        $this->actingAs($u)
            ->post(route('communications.store', $case), $this->payload())
            ->assertForbidden();
    }

    public function test_contabilidad_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::Contabilidad->value);
        $case = $this->caseFor();

        $this->actingAs($u)
            ->post(route('communications.store', $case), $this->payload())
            ->assertForbidden();
    }

    public function test_colaborador_externo_cannot_create(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $case = $this->caseFor($u);

        $this->actingAs($u)
            ->post(route('communications.store', $case), $this->payload())
            ->assertForbidden();
    }

    public function test_abogado_responsible_can_create(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $this->actingAs($abogado)
            ->post(route('communications.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_abogado_not_responsible_cannot_create(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($other);

        $this->actingAs($abogado)
            ->post(route('communications.store', $case), $this->payload())
            ->assertForbidden();
    }

    public function test_administrativo_can_create(): void
    {
        $u = $this->userWithRole(UserRole::Administrativo->value);
        $case = $this->caseFor();

        $this->actingAs($u)
            ->post(route('communications.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_direccion_can_delete(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($direccion)
            ->delete(route('communications.destroy', $com))
            ->assertRedirect();

        self::assertSoftDeleted('communications', ['id' => $com->id]);
    }

    public function test_abogado_cannot_delete(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->delete(route('communications.destroy', $com))
            ->assertForbidden();

        self::assertDatabaseHas('communications', ['id' => $com->id, 'deleted_at' => null]);
    }

    public function test_administrativo_cannot_delete(): void
    {
        $u = $this->userWithRole(UserRole::Administrativo->value);
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($u)
            ->delete(route('communications.destroy', $com))
            ->assertForbidden();
    }
}
