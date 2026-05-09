<?php

namespace Tests\Feature\Reports;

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
 * Reporte de casos por estado. El controller devuelve un array
 * [{status, label, count}] que el frontend convierte a tabla.
 */
class ReportsCaseCountByStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_sees_correct_counts_per_status(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();

        // 3 abiertos, 2 en_tramite, 1 archivado.
        LegalCase::factory()->count(3)->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Abierto->value,
        ]);
        LegalCase::factory()->count(2)->create([
            'client_id' => $client->id,
            'status' => CaseStatus::EnTramite->value,
        ]);
        LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Archivado->value,
        ]);

        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $page->component('reports/index')->has('reports.cases_by_status');
            });

        // Probamos los datos: extraemos del JSON.
        $response = $this->actingAs($admin)->get(route('reports.index'));
        $props = $response->viewData('page')['props'];
        $byStatus = collect($props['reports']['cases_by_status']);

        $this->assertSame(3, (int) $byStatus->firstWhere('status', 'abierto')['count']);
        $this->assertSame(2, (int) $byStatus->firstWhere('status', 'en_tramite')['count']);
        $this->assertSame(1, (int) $byStatus->firstWhere('status', 'archivado')['count']);
    }

    public function test_abogado_sees_only_own_cases_in_counts(): void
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

        $response = $this->actingAs($abogado)->get(route('reports.index'));
        $response->assertOk();

        $props = $response->viewData('page')['props'];
        $byStatus = collect($props['reports']['cases_by_status']);
        $abierto = $byStatus->firstWhere('status', 'abierto');

        // Solo 2 (los suyos), NO 3.
        $this->assertSame(2, (int) ($abierto['count'] ?? 0));
    }
}
