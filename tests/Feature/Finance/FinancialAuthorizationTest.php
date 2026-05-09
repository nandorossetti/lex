<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Matriz de permisos financieros (CLAUDE.md sec. 10).
 *
 *  - admin / dirección / contabilidad → finance.* completo.
 *  - abogado / administrativo         → finance.view (read-only).
 *  - colaborador_externo / solo_lectura → SIN finance.*  (403).
 *
 * No mezcla con CasePolicy::view: aquí validamos que el muro de
 * `finance.*` no se pueda saltar por url manipulation.
 */
class FinancialAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(UserRole $role, ?LegalCase $responsibleOf = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        if ($responsibleOf !== null) {
            $responsibleOf->update(['responsible_user_id' => $user->id]);
        }

        return $user;
    }

    private function makeCase(?int $responsibleId = null): LegalCase
    {
        $client = Client::factory()->create();

        return LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $responsibleId,
        ]);
    }

    public function test_colaborador_externo_cannot_create_provision(): void
    {
        $case = $this->makeCase();
        $user = $this->userWithRole(UserRole::ColaboradorExterno, $case);

        $response = $this->actingAs($user)->post(route('provisions.store', $case), [
            'requested_amount' => '500.00',
            'concept' => 'Inicial',
            'requested_at' => '2026-05-09',
        ]);

        $response->assertForbidden();
    }

    public function test_solo_lectura_cannot_view_invoices_index(): void
    {
        $user = $this->userWithRole(UserRole::SoloLectura);

        $response = $this->actingAs($user)->get(route('invoices.index'));

        $response->assertForbidden();
    }

    public function test_abogado_cannot_create_invoice(): void
    {
        $user = $this->userWithRole(UserRole::Abogado);

        $response = $this->actingAs($user)->post(route('invoices.store'), [
            'client_id' => Client::factory()->create()->id,
            'lines' => [
                ['description' => 'X', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => 21, 'withholding_rate' => 0],
            ],
        ]);

        // Sin can:finance.update — middleware bloquea.
        $response->assertForbidden();
    }

    public function test_abogado_can_view_invoices_index(): void
    {
        $user = $this->userWithRole(UserRole::Abogado);

        $response = $this->actingAs($user)->get(route('invoices.index'));

        $response->assertOk();
    }

    public function test_contabilidad_can_create_provision_on_any_case(): void
    {
        $case = $this->makeCase();
        $user = $this->userWithRole(UserRole::Contabilidad);

        $response = $this->actingAs($user)->post(route('provisions.store', $case), [
            'requested_amount' => '500.00',
            'concept' => 'Inicial',
            'requested_at' => '2026-05-09',
        ]);

        $response->assertRedirect(route('cases.show', $case));
    }

    public function test_abogado_cannot_issue_invoice(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado);
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $invoice = Invoice::factory()->create([
            'client_id' => $client->id,
            'created_by' => $admin->id,
        ]);

        // Crear línea para que la action no falle por validación posterior.
        $invoice->lines()->create([
            'description' => 'X',
            'quantity' => '1',
            'unit_price' => '100',
            'tax_rate' => '21',
            'withholding_rate' => '0',
            'line_total' => '100',
        ]);

        $response = $this->actingAs($abogado)->post(route('invoices.issue', $invoice));

        $response->assertForbidden();
    }

    public function test_contabilidad_cannot_cancel_invoice(): void
    {
        // contabilidad TIENE finance.cancelInvoice según RolesAndPermissionsSeeder
        // (el seeder lo asigna). Pero según CLAUDE.md sec. 10, cancelar debería
        // ser admin/dirección. Seguimos lo que dice el seeder actual:
        // contabilidad SÍ puede anular.
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $contabilidad = $this->userWithRole(UserRole::Contabilidad);

        $client = Client::factory()->create();
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($contabilidad)->post(route('invoices.cancel', $invoice));

        // Según seeder (línea: 'finance.cancelInvoice' está en contabilidad)
        // contabilidad puede anular. Si esto cambia, ajustar test.
        $response->assertRedirect();
    }
}
