<?php

namespace Tests\Feature\Cases;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Confidencialidad de expedientes (CLAUDE.md sec. 7.4 + sec. 10).
 *
 *  - normal:                 visible para todos los roles internos según matriz.
 *  - confidencial:           visible para todos con `cases.view` (no requiere
 *                            permiso adicional).
 *  - muy_confidencial:       requiere `cases.viewSensitive` (solo admin/direccion).
 *  - especialmente_protegido: igual que muy_confidencial.
 *
 * Herencia: si el cliente tiene `default_confidentiality_level = X`, los casos
 * vinculados heredan X salvo override explícito por usuario con permiso
 * `cases.viewSensitive`.
 */
class CaseConfidentialityTest extends TestCase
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
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_normal_case_is_visible_to_all_internal_roles_with_view(): void
    {
        $client = Client::factory()->create();

        $rolesWithCasesView = [
            UserRole::Admin->value,
            UserRole::Direccion->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($rolesWithCasesView as $role) {
            $user = $this->userWithRole($role);
            $case = LegalCase::factory()->create([
                'client_id' => $client->id,
                'responsible_user_id' => null,
                'confidentiality_level' => 'normal',
            ]);

            self::assertTrue(
                Gate::forUser($user)->allows('view', $case),
                "[$role] debería ver caso confidencialidad=normal"
            );
        }
    }

    public function test_muy_confidencial_case_only_visible_to_admin_and_direccion(): void
    {
        $client = Client::factory()->create();

        // admin y direccion: SI ven aunque sea muy_confidencial.
        foreach ([UserRole::Admin->value, UserRole::Direccion->value] as $role) {
            $user = $this->userWithRole($role);
            $case = LegalCase::factory()->create([
                'client_id' => $client->id,
                'responsible_user_id' => null,
                'confidentiality_level' => 'muy_confidencial',
            ]);
            self::assertTrue(
                Gate::forUser($user)->allows('view', $case),
                "[$role] debería ver caso muy_confidencial"
            );
        }

        // Otros roles internos con `cases.view`, INCLUSO si fueran responsables,
        // NO ven sensibles sin `cases.viewSensitive`.
        $rolesSinViewSensitive = [
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($rolesSinViewSensitive as $role) {
            $user = $this->userWithRole($role);
            $case = LegalCase::factory()->create([
                'client_id' => $client->id,
                'responsible_user_id' => $user->id, // aunque sea responsable
                'confidentiality_level' => 'muy_confidencial',
            ]);
            self::assertFalse(
                Gate::forUser($user)->allows('view', $case),
                "[$role] NO debe ver caso muy_confidencial sin viewSensitive"
            );
        }
    }

    public function test_especialmente_protegido_blocks_non_sensitive_roles(): void
    {
        $client = Client::factory()->create();
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'confidentiality_level' => 'especialmente_protegido',
        ]);

        self::assertFalse(
            Gate::forUser($abogado)->allows('view', $case),
            'abogado responsable NO debe ver caso especialmente_protegido sin viewSensitive'
        );

        $direccion = $this->userWithRole(UserRole::Direccion->value);
        self::assertTrue(
            Gate::forUser($direccion)->allows('view', $case),
            'dirección debe ver caso especialmente_protegido'
        );
    }

    public function test_case_inherits_confidentiality_from_client_default_when_omitted(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create([
            'default_confidentiality_level' => 'muy_confidencial',
        ]);

        $response = $this->post(route('cases.store'), [
            'client_id' => $client->id,
            'title' => 'Asunto sensible heredado',
            'legal_area' => 'civil',
            'opened_at' => '2026-05-09',
            // confidentiality_level OMITIDO a propósito.
        ]);

        $response->assertRedirect();

        $case = LegalCase::query()->where('client_id', $client->id)->latest('id')->firstOrFail();
        self::assertSame(
            'muy_confidencial',
            $case->confidentiality_level instanceof \BackedEnum
                ? $case->confidentiality_level->value
                : (string) $case->confidentiality_level,
            'El caso debe heredar default_confidentiality_level del cliente'
        );
    }

    public function test_user_without_view_sensitive_cannot_override_to_lower_level_when_client_is_sensitive(): void
    {
        // Un administrativo NO debe poder bajar la confidencialidad heredada
        // del cliente sensible: el formulario rechaza el override.
        $administrativo = $this->userWithRole(UserRole::Administrativo->value);
        $this->actingAs($administrativo);

        $client = Client::factory()->create([
            'default_confidentiality_level' => 'muy_confidencial',
        ]);

        $response = $this->from(route('cases.create'))->post(route('cases.store'), [
            'client_id' => $client->id,
            'title' => 'Intento de bajar confidencialidad',
            'legal_area' => 'civil',
            'opened_at' => '2026-05-09',
            'confidentiality_level' => 'normal', // sin permiso para esto
        ]);

        $response->assertSessionHasErrors('confidentiality_level');
        self::assertSame(
            0,
            LegalCase::query()->where('client_id', $client->id)->count(),
            'No debe crearse el caso si el override es denegado'
        );
    }

    public function test_user_with_view_sensitive_can_override_inherited_confidentiality(): void
    {
        // Admin (Gate::before) puede crear caso con confidencialidad libre,
        // incluso por debajo del default del cliente.
        $admin = $this->userWithRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create([
            'default_confidentiality_level' => 'muy_confidencial',
        ]);

        $response = $this->post(route('cases.store'), [
            'client_id' => $client->id,
            'title' => 'Override autorizado',
            'legal_area' => 'civil',
            'opened_at' => '2026-05-09',
            'confidentiality_level' => 'normal',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $case = LegalCase::query()->where('client_id', $client->id)->latest('id')->firstOrFail();
        self::assertSame(
            'normal',
            $case->confidentiality_level instanceof \BackedEnum
                ? $case->confidentiality_level->value
                : (string) $case->confidentiality_level,
        );
    }
}
