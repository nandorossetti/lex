<?php

namespace Tests\Feature\Settings\Users;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LastAdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_cannot_delete_the_last_admin_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->delete(route('settings.users.destroy', $admin))
            ->assertSessionHasErrors();

        self::assertNotNull(User::find($admin->id), 'Last admin must not be deleted');
    }

    public function test_cannot_remove_admin_role_from_the_last_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->put(route('settings.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'roles' => [UserRole::Direccion->value],
                'is_active' => true,
            ])
            ->assertSessionHasErrors('roles');

        $admin->refresh();
        self::assertTrue($admin->hasRole(UserRole::Admin->value), 'Admin role must remain');
    }

    public function test_cannot_deactivate_the_last_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->put(route('settings.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'roles' => [UserRole::Admin->value],
                'is_active' => false,
            ])
            ->assertSessionHasErrors('is_active');

        $admin->refresh();
        self::assertTrue($admin->is_active);
    }

    public function test_can_remove_admin_role_when_another_admin_exists(): void
    {
        $admin1 = User::factory()->create();
        $admin1->assignRole(UserRole::Admin->value);
        $admin2 = User::factory()->create();
        $admin2->assignRole(UserRole::Admin->value);

        $this->actingAs($admin1)
            ->put(route('settings.users.update', $admin2), [
                'name' => $admin2->name,
                'email' => $admin2->email,
                'roles' => [UserRole::Direccion->value],
                'is_active' => true,
            ])
            ->assertSessionDoesntHaveErrors();

        $admin2->refresh();
        self::assertFalse($admin2->hasRole(UserRole::Admin->value));
        self::assertTrue($admin2->hasRole(UserRole::Direccion->value));
    }

    public function test_changing_user_roles_records_permission_changed_audit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $target = User::factory()->create();
        $target->assignRole(UserRole::Abogado->value);

        AuditLog::query()->delete();

        $this->actingAs($admin)
            ->put(route('settings.users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'roles' => [UserRole::Direccion->value],
                'is_active' => true,
            ])
            ->assertSessionDoesntHaveErrors();

        $log = AuditLog::query()
            ->where('action', AuditAction::PermissionChanged->value)
            ->where('entity_type', User::class)
            ->where('entity_id', $target->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'permission.changed audit log not recorded for role change');
        self::assertSame([UserRole::Abogado->value], $log->metadata['old_roles'] ?? null);
        self::assertSame([UserRole::Direccion->value], $log->metadata['new_roles'] ?? null);
    }

    public function test_creating_user_with_roles_records_permission_changed_audit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        AuditLog::query()->delete();

        $this->actingAs($admin)
            ->post(route('settings.users.store'), [
                'name' => 'Nuevo Abogado',
                'email' => 'nuevo@lex.local',
                'password' => 'PassSegura1!',
                'roles' => [UserRole::Abogado->value],
                'is_active' => true,
            ])
            ->assertSessionDoesntHaveErrors();

        $newUser = User::where('email', 'nuevo@lex.local')->firstOrFail();

        $log = AuditLog::query()
            ->where('action', AuditAction::PermissionChanged->value)
            ->where('entity_type', User::class)
            ->where('entity_id', $newUser->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'permission.changed must be recorded when creating user with roles');
        self::assertSame([UserRole::Abogado->value], $log->metadata['roles'] ?? null);
        self::assertSame('user.created', $log->metadata['reason'] ?? null);
    }
}
