<?php

namespace Tests\Feature\Settings\Audit;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuditViewerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_view_audit_log(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->get(route('settings.audit.index'))
            ->assertOk();
    }

    public function test_direccion_can_view_audit_log(): void
    {
        $direccion = User::factory()->create();
        $direccion->assignRole(UserRole::Direccion->value);

        $this->actingAs($direccion)
            ->get(route('settings.audit.index'))
            ->assertOk();
    }

    public function test_other_roles_cannot_view_audit_log(): void
    {
        $forbiddenRoles = [
            UserRole::Abogado,
            UserRole::Administrativo,
            UserRole::Contabilidad,
            UserRole::ColaboradorExterno,
            UserRole::SoloLectura,
        ];

        foreach ($forbiddenRoles as $role) {
            $user = User::factory()->create();
            $user->assignRole($role->value);

            $this->actingAs($user)
                ->get(route('settings.audit.index'))
                ->assertForbidden();
        }
    }
}
