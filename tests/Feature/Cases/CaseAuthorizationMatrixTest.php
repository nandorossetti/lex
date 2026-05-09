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
 * Cobertura de App\Policies\CasePolicy (Fase 3).
 *
 * Matriz canónica (CLAUDE.md sec. 10):
 *
 *   role               | viewAny | view | create | update | archive | delete | viewAll | viewSensitive
 *   admin              | sí      | sí   | sí     | sí     | sí      | sí     | sí      | sí
 *   direccion          | sí      | sí   | sí     | sí     | sí      | sí     | sí      | sí
 *   abogado*           | sí      | sí*  | sí     | sí*    | sí*     | no     | no      | no
 *   administrativo     | sí      | sí   | sí     | sí     | no      | no     | no      | no
 *   contabilidad       | sí      | sí   | no     | no     | no      | no     | no      | no
 *   colaborador_externo| no      | sí*  | no     | no     | no      | no     | no      | no
 *   solo_lectura       | sí      | sí   | no     | no     | no      | no     | no      | no
 *
 *   * Restricciones contextuales: abogado y colaborador_externo solo
 *     ven/editan casos donde son `responsible_user_id` (o donde el plan
 *     futuro defina vínculo equivalente). Para los tests asumimos que la
 *     CasePolicy aplica `responsible_user_id` como única restricción
 *     contextual del MVP.
 */
class CaseAuthorizationMatrixTest extends TestCase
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

    /**
     * Crea un caso de confidencialidad normal con un responsable concreto.
     */
    private function caseFor(?User $responsible = null): LegalCase
    {
        $client = Client::factory()->create();

        return LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $responsible?->id,
            'confidentiality_level' => 'normal',
        ]);
    }

    public function test_view_any_is_blocked_only_for_colaborador_externo(): void
    {
        $allowed = [
            UserRole::Admin->value,
            UserRole::Direccion->value,
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($allowed as $role) {
            $user = $this->userWithRole($role);
            self::assertTrue(
                Gate::forUser($user)->allows('viewAny', LegalCase::class),
                "[$role] debería poder hacer viewAny"
            );
        }

        $colab = $this->userWithRole(UserRole::ColaboradorExterno->value);
        self::assertFalse(
            Gate::forUser($colab)->allows('viewAny', LegalCase::class),
            'colaborador_externo no debe poder ver listado global'
        );
    }

    public function test_create_is_allowed_only_for_admin_direccion_abogado_administrativo(): void
    {
        $allowed = [
            UserRole::Admin->value,
            UserRole::Direccion->value,
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
        ];

        foreach ($allowed as $role) {
            $user = $this->userWithRole($role);
            self::assertTrue(
                Gate::forUser($user)->allows('create', LegalCase::class),
                "[$role] debería poder crear expedientes"
            );
        }

        foreach ([UserRole::Contabilidad, UserRole::ColaboradorExterno, UserRole::SoloLectura] as $role) {
            $user = $this->userWithRole($role->value);
            self::assertFalse(
                Gate::forUser($user)->allows('create', LegalCase::class),
                "[{$role->value}] NO debería poder crear expedientes"
            );
        }
    }

    public function test_view_normal_case_for_each_role_when_responsible(): void
    {
        // Para cada rol, al ser responsable del caso, debería verlo (si el rol
        // tiene `cases.view`). Colaborador externo SI responsable también.
        $roles = [
            UserRole::Admin->value,
            UserRole::Direccion->value,
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::SoloLectura->value,
            UserRole::ColaboradorExterno->value,
        ];

        foreach ($roles as $role) {
            $user = $this->userWithRole($role);
            $case = $this->caseFor($user);

            self::assertTrue(
                Gate::forUser($user)->allows('view', $case),
                "[$role] debería poder ver su propio caso (responsable)"
            );
        }
    }

    public function test_abogado_not_responsible_cannot_view_or_update_or_archive(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($other);

        self::assertFalse(
            Gate::forUser($abogado)->allows('view', $case),
            'Abogado no responsable NO debe ver caso ajeno'
        );
        self::assertFalse(
            Gate::forUser($abogado)->allows('update', $case),
            'Abogado no responsable NO debe editar caso ajeno'
        );
        self::assertFalse(
            Gate::forUser($abogado)->allows('archive', $case),
            'Abogado no responsable NO debe archivar caso ajeno'
        );
    }

    public function test_colaborador_externo_not_responsible_cannot_view(): void
    {
        $colab = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($other);

        self::assertFalse(
            Gate::forUser($colab)->allows('view', $case),
            'Colaborador externo NO debe ver caso si no es responsable'
        );
    }

    public function test_update_normal_case_matrix_for_responsible(): void
    {
        // Cuando el usuario es responsable, los roles con `cases.update`
        // (admin, direccion, abogado, administrativo) pueden editar.
        $allowed = [
            UserRole::Admin->value,
            UserRole::Direccion->value,
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
        ];

        foreach ($allowed as $role) {
            $user = $this->userWithRole($role);
            $case = $this->caseFor($user);
            self::assertTrue(
                Gate::forUser($user)->allows('update', $case),
                "[$role] responsable debería poder editar caso"
            );
        }

        // Sin permiso `cases.update`: contabilidad, colaborador_externo, solo_lectura.
        foreach ([UserRole::Contabilidad, UserRole::ColaboradorExterno, UserRole::SoloLectura] as $role) {
            $user = $this->userWithRole($role->value);
            $case = $this->caseFor($user); // aunque sea responsable
            self::assertFalse(
                Gate::forUser($user)->allows('update', $case),
                "[{$role->value}] NO debería poder editar (falta permiso)"
            );
        }
    }

    public function test_archive_only_for_admin_direccion_or_responsible_abogado(): void
    {
        // admin y direccion: archivar siempre.
        foreach ([UserRole::Admin->value, UserRole::Direccion->value] as $role) {
            $user = $this->userWithRole($role);
            $case = $this->caseFor(); // sin responsable
            self::assertTrue(
                Gate::forUser($user)->allows('archive', $case),
                "[$role] debería archivar cualquier caso"
            );
        }

        // abogado responsable: archiva.
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $caseSuyo = $this->caseFor($abogado);
        self::assertTrue(
            Gate::forUser($abogado)->allows('archive', $caseSuyo),
            'Abogado responsable debe poder archivar su caso'
        );

        // administrativo NO archiva (no tiene cases.archive).
        $admin = $this->userWithRole(UserRole::Administrativo->value);
        $caseAdmin = $this->caseFor($admin);
        self::assertFalse(
            Gate::forUser($admin)->allows('archive', $caseAdmin),
            'Administrativo NO debe archivar (sin permiso cases.archive)'
        );
    }

    public function test_delete_only_for_admin_and_direccion(): void
    {
        $allowed = [UserRole::Admin->value, UserRole::Direccion->value];

        foreach ($allowed as $role) {
            $user = $this->userWithRole($role);
            $case = $this->caseFor();
            self::assertTrue(
                Gate::forUser($user)->allows('delete', $case),
                "[$role] debe poder borrar caso"
            );
        }

        $denied = [
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::ColaboradorExterno->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($denied as $role) {
            $user = $this->userWithRole($role);
            $case = $this->caseFor($user);
            self::assertFalse(
                Gate::forUser($user)->allows('delete', $case),
                "[$role] NO debe poder borrar caso"
            );
        }
    }

    public function test_view_all_only_admin_and_direccion(): void
    {
        foreach ([UserRole::Admin->value, UserRole::Direccion->value] as $role) {
            $user = $this->userWithRole($role);
            self::assertTrue(
                Gate::forUser($user)->allows('viewAll', LegalCase::class),
                "[$role] debe tener viewAll"
            );
        }

        $denied = [
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::ColaboradorExterno->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($denied as $role) {
            $user = $this->userWithRole($role);
            self::assertFalse(
                Gate::forUser($user)->allows('viewAll', LegalCase::class),
                "[$role] NO debe tener viewAll"
            );
        }
    }

    public function test_view_sensitive_only_admin_and_direccion(): void
    {
        foreach ([UserRole::Admin->value, UserRole::Direccion->value] as $role) {
            $user = $this->userWithRole($role);
            self::assertTrue(
                Gate::forUser($user)->allows('viewSensitive', LegalCase::class),
                "[$role] debe tener viewSensitive"
            );
        }

        $denied = [
            UserRole::Abogado->value,
            UserRole::Administrativo->value,
            UserRole::Contabilidad->value,
            UserRole::ColaboradorExterno->value,
            UserRole::SoloLectura->value,
        ];

        foreach ($denied as $role) {
            $user = $this->userWithRole($role);
            self::assertFalse(
                Gate::forUser($user)->allows('viewSensitive', LegalCase::class),
                "[$role] NO debe tener viewSensitive"
            );
        }
    }
}
