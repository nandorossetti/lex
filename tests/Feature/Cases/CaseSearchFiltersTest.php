<?php

namespace Tests\Feature\Cases;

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
 * Listado de expedientes con búsqueda y filtros (Fase 3).
 *  - q: búsqueda libre sobre title/subject/number/legacy_number
 *    (GIN tsvector spanish, ver migración cases_search_idx).
 *  - legal_area: filtro por enum LegalArea.
 *  - status: filtro por enum CaseStatus.
 *  - responsible: filtro por responsible_user_id.
 *
 * El controller filtra en servidor y devuelve resultados via Inertia.
 */
class CaseSearchFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        return $admin;
    }

    /**
     * Crea los tres casos canónicos del test, con titles distintos y
     * configuración variada.
     *
     * @return array{accidente:LegalCase,despido:LegalCase,herencia:LegalCase}
     */
    private function seedCases(?User $responsible = null): array
    {
        $client = Client::factory()->create();

        $accidente = LegalCase::factory()->create([
            'client_id' => $client->id,
            'title' => 'Demanda accidente',
            'legal_area' => 'civil',
            'status' => 'abierto',
            'responsible_user_id' => $responsible?->id,
        ]);

        $despido = LegalCase::factory()->create([
            'client_id' => $client->id,
            'title' => 'Despido laboral',
            'legal_area' => 'laboral',
            'status' => 'en_tramite',
            'responsible_user_id' => $responsible?->id,
        ]);

        $herencia = LegalCase::factory()->create([
            'client_id' => $client->id,
            'title' => 'Herencia familia',
            'legal_area' => 'familia',
            'status' => 'pendiente_documentacion',
            'responsible_user_id' => null,
        ]);

        return compact('accidente', 'despido', 'herencia');
    }

    public function test_q_filter_finds_only_matching_title(): void
    {
        $admin = $this->admin();
        $cases = $this->seedCases();

        $this->actingAs($admin)
            ->get(route('cases.index', ['q' => 'accidente']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/index')
                ->where('cases.data.0.id', $cases['accidente']->id)
                ->where('cases.meta.total', 1)
            );
    }

    public function test_legal_area_filter_returns_only_that_area(): void
    {
        $admin = $this->admin();
        $cases = $this->seedCases();

        $this->actingAs($admin)
            ->get(route('cases.index', ['legal_area' => 'laboral']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/index')
                ->where('cases.data.0.id', $cases['despido']->id)
                ->where('cases.meta.total', 1)
            );
    }

    public function test_status_filter_returns_only_that_status(): void
    {
        $admin = $this->admin();
        $cases = $this->seedCases();

        $this->actingAs($admin)
            ->get(route('cases.index', ['status' => 'abierto']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/index')
                ->where('cases.data.0.id', $cases['accidente']->id)
                ->where('cases.meta.total', 1)
            );
    }

    public function test_responsible_filter_returns_only_cases_for_that_user(): void
    {
        $admin = $this->admin();
        $responsable = User::factory()->create();
        $responsable->assignRole(UserRole::Abogado->value);

        $cases = $this->seedCases($responsable);
        // accidente y despido tienen responsible_user_id; herencia no.

        $this->actingAs($admin)
            ->get(route('cases.index', ['responsible' => $responsable->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/index')
                ->where('cases.meta.total', 2)
            );
    }

    public function test_q_and_legal_area_combined_filter(): void
    {
        $admin = $this->admin();
        $cases = $this->seedCases();

        $this->actingAs($admin)
            ->get(route('cases.index', ['q' => 'despido', 'legal_area' => 'laboral']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/index')
                ->where('cases.data.0.id', $cases['despido']->id)
                ->where('cases.meta.total', 1)
            );
    }
}
