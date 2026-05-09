<?php

namespace Tests\Feature\Reports;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Informes: solo `audit.view` (admin/dirección) ven el reporte global. Los
 * abogados acceden pero ven una versión recortada (solo sus casos). Roles
 * sin acceso reciben 403.
 */
class ReportsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_view_full_reports(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('canViewAll', true)
            );
    }

    public function test_direccion_can_view_full_reports(): void
    {
        $direccion = User::factory()->create();
        $direccion->assignRole(UserRole::Direccion->value);

        $this->actingAs($direccion)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('canViewAll', true)
            );
    }

    public function test_abogado_views_only_own_cases(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $this->actingAs($abogado)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('canViewAll', false)
            );
    }

    public function test_colaborador_externo_blocked(): void
    {
        $colab = User::factory()->create();
        $colab->assignRole(UserRole::ColaboradorExterno->value);

        $this->actingAs($colab)
            ->get(route('reports.index'))
            ->assertForbidden();
    }

    public function test_unauthenticated_redirected(): void
    {
        $this->get(route('reports.index'))
            ->assertRedirect(route('login'));
    }
}
