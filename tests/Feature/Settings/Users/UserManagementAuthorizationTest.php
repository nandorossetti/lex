<?php

namespace Tests\Feature\Settings\Users;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserManagementAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_view_user_management(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->get(route('settings.users.index'))
            ->assertOk();
    }

    public function test_non_admin_roles_cannot_view_user_management(): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Admin) {
                continue;
            }
            $user = User::factory()->create();
            $user->assignRole($role->value);

            $this->actingAs($user)
                ->get(route('settings.users.index'))
                ->assertForbidden();
        }
    }

    public function test_guests_are_redirected_from_user_management(): void
    {
        $this->get(route('settings.users.index'))
            ->assertRedirect(route('login'));
    }
}
