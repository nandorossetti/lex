<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Base para los tests unitarios de Policies: siembra roles/permisos reales
 * (RolesAndPermissionsSeeder) y expone un helper para crear usuarios con rol.
 *
 * Las Policies se prueban llamando a sus métodos directamente — sin pasar por
 * HTTP — para aislar la lógica de autorización (admin se concede en
 * Gate::before, fuera de las Policies, así que aquí NO se prueba admin: ese
 * camino lo cubren los tests Feature).
 */
abstract class PolicyTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user->fresh();
    }
}
