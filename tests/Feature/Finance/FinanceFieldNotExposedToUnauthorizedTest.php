<?php

namespace Tests\Feature\Finance;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Defensa anti-leak (CLAUDE.md sec. 12).
 *
 * Roles sin `finance.view` (colaborador_externo, solo_lectura) NO deben
 * recibir economy/balance/provisions/payments/expenses/invoices en el
 * payload de la ficha de expediente. El frontend confía en este filtrado
 * para no renderizar la pestaña Economía.
 */
class FinanceFieldNotExposedToUnauthorizedTest extends TestCase
{
    use RefreshDatabase;

    private LegalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $client = Client::factory()->create();
        $this->case = LegalCase::factory()->create(['client_id' => $client->id]);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        // Crear al menos un movimiento para asegurar que el JSON podría
        // exponer datos económicos si no se filtran.
        Provision::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'created_by' => $admin->id,
        ]);
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '100.00',
            'created_by' => $admin->id,
        ]);
    }

    public function test_colaborador_externo_does_not_receive_economy_data(): void
    {
        $colab = User::factory()->create();
        $colab->assignRole(UserRole::ColaboradorExterno->value);
        $this->case->update(['responsible_user_id' => $colab->id]);

        $response = $this->actingAs($colab)->get(route('cases.show', $this->case));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->where('economy', null)
            ->where('permissions.canViewFinance', false)
        );
    }

    public function test_solo_lectura_does_not_receive_economy_data(): void
    {
        $solo = User::factory()->create();
        $solo->assignRole(UserRole::SoloLectura->value);

        $response = $this->actingAs($solo)->get(route('cases.show', $this->case));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->where('economy', null)
            ->where('permissions.canViewFinance', false)
        );
    }

    public function test_abogado_responsible_receives_economy_data(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        $this->case->update(['responsible_user_id' => $abogado->id]);

        $response = $this->actingAs($abogado)->get(route('cases.show', $this->case));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->has('economy')
            ->where('permissions.canViewFinance', true)
            ->where('permissions.canManageFinance', false) // solo lectura financiera
        );
    }

    public function test_contabilidad_can_manage_finance_on_any_case(): void
    {
        $cont = User::factory()->create();
        $cont->assignRole(UserRole::Contabilidad->value);

        $response = $this->actingAs($cont)->get(route('cases.show', $this->case));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->has('economy.balance')
            ->where('permissions.canViewFinance', true)
            ->where('permissions.canManageFinance', true)
        );
    }
}
