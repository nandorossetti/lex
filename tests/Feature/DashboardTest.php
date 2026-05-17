<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Dashboard fusionado con Informes (CLAUDE.md sec. 8).
 *
 * El dashboard sirve a todos los autenticados con scope contextual:
 *  - Admin / Dirección: vista global del despacho.
 *  - Abogado / Colaborador: solo expedientes asignados.
 *  - Contabilidad ve KPIs y bloques financieros (`canViewFinance`).
 *
 * /informes redirige permanentemente a /dashboard (compatibilidad
 * hacia atrás con bookmarks y notificaciones antiguas).
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_visit_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->has('kpis')
                ->has('cases_by_status')
                ->has('cases_by_legal_area')
                ->has('cases_by_responsible')
                ->has('monthly_cases')
                ->has('upcoming_trials')
                ->has('overdue_tasks')
                ->has('critical_deadlines')
                ->has('stale_cases')
                ->has('recent_documents')
                ->has('recent_communications')
                ->has('permissions.canViewFinance')
                ->has('permissions.canViewAll')
            );
    }

    public function test_admin_sees_all_cases_in_status_breakdown(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();

        LegalCase::factory()->count(3)->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Abierto->value,
        ]);
        LegalCase::factory()->count(2)->create([
            'client_id' => $client->id,
            'status' => CaseStatus::EnTramite->value,
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();

        $byStatus = collect($response->viewData('page')['props']['cases_by_status']);

        $this->assertSame(3, (int) $byStatus->firstWhere('status', 'abierto')['count']);
        $this->assertSame(2, (int) $byStatus->firstWhere('status', 'en_tramite')['count']);
    }

    public function test_abogado_only_sees_own_cases_in_breakdown(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $other = User::factory()->create();
        $other->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();

        LegalCase::factory()->count(2)->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Abierto->value,
            'responsible_user_id' => $abogado->id,
        ]);
        LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Abierto->value,
            'responsible_user_id' => $other->id,
        ]);

        $response = $this->actingAs($abogado)->get(route('dashboard'));
        $response->assertOk();

        $byStatus = collect($response->viewData('page')['props']['cases_by_status']);
        $abierto = $byStatus->firstWhere('status', 'abierto');

        $this->assertSame(2, (int) ($abierto['count'] ?? 0));

        $props = $response->viewData('page')['props'];
        $this->assertFalse($props['permissions']['canViewAll']);
    }

    public function test_admin_has_can_view_all_true(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('permissions.canViewAll', true)
            );
    }

    public function test_direccion_has_can_view_all_true(): void
    {
        $direccion = User::factory()->create();
        $direccion->assignRole(UserRole::Direccion->value);

        $this->actingAs($direccion)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('permissions.canViewAll', true)
            );
    }

    public function test_contabilidad_sees_finance_blocks(): void
    {
        $contab = User::factory()->create();
        $contab->assignRole(UserRole::Contabilidad->value);

        $this->actingAs($contab)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('permissions.canViewFinance', true)
                ->has('top_clients')
                ->has('pending_provisions')
                ->has('monthly_finance')
            );
    }

    public function test_colaborador_externo_does_not_see_finance_blocks(): void
    {
        $colab = User::factory()->create();
        $colab->assignRole(UserRole::ColaboradorExterno->value);

        $response = $this->actingAs($colab)->get(route('dashboard'));
        $response->assertOk();

        $props = $response->viewData('page')['props'];

        $this->assertFalse($props['permissions']['canViewFinance']);
        $this->assertNull($props['top_clients']);
        $this->assertNull($props['pending_provisions']);
        $this->assertNull($props['monthly_finance']);
        $this->assertArrayNotHasKey('invoiced_open_total', $props['kpis']);
    }

    public function test_legacy_informes_redirects_to_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $this->actingAs($user)
            ->get('/informes')
            ->assertRedirect('/dashboard');
    }
}
