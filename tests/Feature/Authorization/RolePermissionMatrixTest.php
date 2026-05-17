<?php

namespace Tests\Feature\Authorization;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolePermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Matriz canónica rol → permisos (sec. 10 CLAUDE.md).
     * Las restricciones contextuales (responsable del expediente,
     * confidencialidad, mismo cliente…) las aplican las Policies.
     * Aquí sólo se valida el conjunto de permisos *base*.
     *
     * @return array<string, array<int,string>>
     */
    private function expectedMatrix(): array
    {
        return [
            UserRole::Direccion->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update',
                'cases.archive', 'cases.delete', 'cases.viewAll', 'cases.viewSensitive',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update', 'clients.delete',
                'documents.view', 'documents.upload', 'documents.download', 'documents.delete',
                'communications.view', 'communications.create', 'communications.update', 'communications.delete',
                'events.view', 'events.create', 'events.update', 'events.delete',
                'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign',
                'finance.view', 'finance.update', 'finance.issueInvoice', 'finance.cancelInvoice',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link', 'lexnet.delete',
                'email.use',
                'audit.view',
            ],
            UserRole::Abogado->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update', 'cases.archive',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update',
                'documents.view', 'documents.upload', 'documents.download',
                'communications.view', 'communications.create', 'communications.update',
                'events.view', 'events.create', 'events.update',
                'tasks.view', 'tasks.create', 'tasks.update',
                'finance.view',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link',
                'email.use',
            ],
            UserRole::Administrativo->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update',
                'documents.view', 'documents.upload', 'documents.download',
                'communications.view', 'communications.create', 'communications.update',
                'events.view', 'events.create', 'events.update',
                'tasks.view', 'tasks.create', 'tasks.update',
                'finance.view',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link',
                'email.use',
            ],
            UserRole::Contabilidad->value => [
                'cases.viewAny', 'cases.view',
                'clients.viewAny', 'clients.view',
                'documents.view', 'documents.upload', 'documents.download',
                'finance.view', 'finance.update', 'finance.issueInvoice', 'finance.cancelInvoice',
            ],
            UserRole::ColaboradorExterno->value => [
                'cases.view',
                // Fase 4: subida limitada al expediente del que es responsable
                // (la restricción contextual la aplica DocumentPolicy).
                'documents.view', 'documents.upload', 'documents.download',
            ],
            UserRole::SoloLectura->value => [
                'cases.viewAny', 'cases.view',
                'clients.viewAny', 'clients.view',
                'documents.view',
                'communications.view',
                'events.view',
                'tasks.view',
                'lexnet.view',
            ],
        ];
    }

    public function test_admin_role_has_every_registered_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $allPermissions = Permission::pluck('name')->all();
        self::assertNotEmpty($allPermissions, 'Seeder must register permissions.');

        foreach ($allPermissions as $perm) {
            self::assertTrue(
                $admin->hasPermissionTo($perm),
                "Admin should have permission [$perm]"
            );
        }
    }

    public function test_each_role_has_exactly_its_expected_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->expectedMatrix() as $roleName => $expected) {
            $user = User::factory()->create();
            $user->assignRole($roleName);

            $actual = $user->getAllPermissions()->pluck('name')->sort()->values()->all();
            sort($expected);

            self::assertSame(
                $expected,
                $actual,
                "Role [$roleName] permission set diverges from matrix."
            );
        }
    }

    public function test_admin_management_permissions_are_admin_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create();
            $user->assignRole($role->value);

            $isAdmin = $role === UserRole::Admin;

            self::assertSame($isAdmin, $user->hasPermissionTo('users.manage'),
                "users.manage availability is wrong for role [{$role->value}]");
            self::assertSame($isAdmin, $user->hasPermissionTo('settings.manage'),
                "settings.manage availability is wrong for role [{$role->value}]");
        }
    }
}
