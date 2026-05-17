<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de los controladores del ciclo de vida de factura (Fase 7):
 * Index, Show, Create, Edit, Store, Update — incluyendo respuestas Inertia,
 * autorización y recálculo de totales por el backend.
 *
 * Las transiciones emitir/anular y las validaciones de pago tienen su
 * cobertura en InvoiceCancellationTest, FinancialAuthorizationTest,
 * PaymentInvoiceLinkValidationTest e InvoiceNumberSequenceTest; aquí se
 * cubren los huecos de los controladores y form requests.
 */
class InvoiceLifecycleControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Client $client;

    private LegalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(UserRole::Admin->value);
        $this->actingAs($this->admin);

        $this->client = Client::factory()->create();
        $this->case = LegalCase::factory()->create(['client_id' => $this->client->id]);
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function validLines(): array
    {
        return [
            ['description' => 'Honorarios', 'quantity' => '2', 'unit_price' => '100.00', 'tax_rate' => '21', 'withholding_rate' => '15'],
            ['description' => 'Suplido', 'quantity' => '1', 'unit_price' => '50.00', 'tax_rate' => '0', 'withholding_rate' => '0'],
        ];
    }

    // ---------------------------------------------------------------------
    // Create / Index / Show / Edit — Inertia rendering
    // ---------------------------------------------------------------------

    public function test_create_page_renders_with_defaults(): void
    {
        $this->get(route('invoices.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('invoices/create')
                ->where('defaults.tax_rates', [0, 4, 10, 21])
                ->where('defaults.withholding_rates', [0, 7, 15, 19]));
    }

    public function test_create_page_forbidden_without_finance_update(): void
    {
        $this->actingAs($this->userWithRole(UserRole::SoloLectura))
            ->get(route('invoices.create'))
            ->assertForbidden();
    }

    public function test_index_lists_invoices_and_exposes_permissions(): void
    {
        Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);

        $this->get(route('invoices.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('invoices/index')
                ->has('invoices.data', 1)
                ->where('permissions.canCreate', true)
                ->has('options.statuses'));
    }

    public function test_index_filters_by_status_and_query(): void
    {
        Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'invoice_number' => 'FCT2026/90001',
            'created_by' => $this->admin->id,
        ]);
        Invoice::factory()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);

        // Filtro por status: sólo la emitida.
        $this->get(route('invoices.index', ['status' => InvoiceStatus::Emitida->value]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('invoices.data', 1)
                ->where('filters.status', InvoiceStatus::Emitida->value));

        // Filtro por número de factura.
        $this->get(route('invoices.index', ['q' => 'FCT2026/90001']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('invoices.data', 1)
                ->where('filters.q', 'FCT2026/90001'));

        // Status inválido se ignora (devuelve todo).
        $this->get(route('invoices.index', ['status' => 'no-existe']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('invoices.data', 2));
    }

    public function test_index_query_filter_matches_client_name(): void
    {
        $namedClient = Client::factory()->create(['name' => 'Zoraida', 'surname' => 'Pérez', 'business_name' => null]);
        Invoice::factory()->issued()->create([
            'client_id' => $namedClient->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);

        $this->get(route('invoices.index', ['q' => 'Zoraida']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('invoices.data', 1));
    }

    public function test_index_forbidden_for_role_without_finance_view(): void
    {
        // colaborador_externo no tiene finance.view.
        $this->actingAs($this->userWithRole(UserRole::ColaboradorExterno))
            ->get(route('invoices.index'))
            ->assertForbidden();
    }

    public function test_show_renders_invoice_with_lines_and_payments(): void
    {
        // Se usa rol contabilidad (finance.* sin ser admin): el Gate::before
        // de admin saltaría toda policy y la restricción borrador-only de
        // InvoicePolicy::update no podría observarse.
        $contabilidad = $this->userWithRole(UserRole::Contabilidad);

        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'Honorarios', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->actingAs($contabilidad)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('invoices/show')
                ->where('invoice.id', $invoice->id)
                ->has('lines', 1)
                ->has('payments')
                ->where('permissions.canEdit', false) // emitida no editable (policy)
                ->where('permissions.canCancel', true));
    }

    public function test_show_admin_super_role_bypasses_draft_only_policy(): void
    {
        // Documenta el comportamiento de Gate::before: el admin ve canEdit=true
        // incluso en facturas emitidas. La protección efectiva la aporta la
        // action IssueInvoice/UpdateInvoiceDraft + la policy para no-admins.
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'L', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('permissions.canEdit', true));
    }

    public function test_show_forbidden_when_case_not_accessible_by_abogado(): void
    {
        // Abogado sin acceso al caso: la InvoicePolicy::view exige view del caso.
        $abogado = $this->userWithRole(UserRole::Abogado);
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($abogado)
            ->get(route('invoices.show', $invoice))
            ->assertForbidden();
    }

    public function test_edit_renders_for_draft(): void
    {
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'L1', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->get(route('invoices.edit', $invoice))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('invoices/edit')
                ->where('invoice.id', $invoice->id)
                ->has('lines', 1));
    }

    public function test_edit_forbidden_for_issued_invoice_non_admin(): void
    {
        // InvoicePolicy::update sólo permite borradores. Se prueba con
        // contabilidad porque admin bypasea la policy (Gate::before).
        $contabilidad = $this->userWithRole(UserRole::Contabilidad);
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($contabilidad)
            ->get(route('invoices.edit', $invoice))
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Store — happy path + totals recalculated server-side
    // ---------------------------------------------------------------------

    public function test_store_creates_draft_with_backend_calculated_totals(): void
    {
        $response = $this->post(route('invoices.store'), [
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'notes' => 'Factura de prueba',
            // El cliente intenta inyectar totales: deben ignorarse.
            'base_amount' => '99999.99',
            'total_amount' => '0.01',
            'lines' => $this->validLines(),
        ]);

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame(InvoiceStatus::Borrador->value, $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status);
        $this->assertNull($invoice->invoice_number);
        $this->assertNull($invoice->issued_at);
        $this->assertSame($this->admin->id, $invoice->created_by);

        // base = 2*100 + 1*50 = 250
        $this->assertSame('250.00', (string) $invoice->base_amount);
        // IVA = 21% sobre la línea de 200 = 42 ; segunda línea 0
        $this->assertSame('42.00', (string) $invoice->vat_amount);
        // retención = 15% sobre 200 = 30
        $this->assertSame('30.00', (string) $invoice->withholding_amount);
        // total = 250 + 42 - 30 = 262
        $this->assertSame('262.00', (string) $invoice->total_amount);

        $this->assertCount(2, $invoice->lines);
    }

    public function test_store_without_case_creates_global_client_invoice(): void
    {
        $this->post(route('invoices.store'), [
            'client_id' => $this->client->id,
            'lines' => [['description' => 'X', 'quantity' => '1', 'unit_price' => '100', 'tax_rate' => '0', 'withholding_rate' => '0']],
        ])->assertRedirect();

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertNull($invoice->case_id);
        $this->assertSame('100.00', (string) $invoice->total_amount);
    }

    public function test_store_validation_rejects_missing_lines(): void
    {
        $this->from(route('invoices.create'))
            ->post(route('invoices.store'), [
                'client_id' => $this->client->id,
            ])
            ->assertSessionHasErrors('lines');

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_store_validation_rejects_invalid_client(): void
    {
        $this->post(route('invoices.store'), [
            'client_id' => 999999,
            'lines' => $this->validLines(),
        ])->assertSessionHasErrors('client_id');
    }

    public function test_store_validation_rejects_bad_tax_rate(): void
    {
        $this->post(route('invoices.store'), [
            'client_id' => $this->client->id,
            'lines' => [['description' => 'X', 'quantity' => '1', 'unit_price' => '100', 'tax_rate' => '99', 'withholding_rate' => '0']],
        ])->assertSessionHasErrors('lines.0.tax_rate');
    }

    public function test_store_validation_rejects_non_positive_quantity(): void
    {
        $this->post(route('invoices.store'), [
            'client_id' => $this->client->id,
            'lines' => [['description' => 'X', 'quantity' => '0', 'unit_price' => '100', 'tax_rate' => '0', 'withholding_rate' => '0']],
        ])->assertSessionHasErrors('lines.0.quantity');
    }

    public function test_store_validation_rejects_negative_unit_price(): void
    {
        $this->post(route('invoices.store'), [
            'client_id' => $this->client->id,
            'lines' => [['description' => 'X', 'quantity' => '1', 'unit_price' => '-5', 'tax_rate' => '0', 'withholding_rate' => '0']],
        ])->assertSessionHasErrors('lines.0.unit_price');
    }

    public function test_store_forbidden_for_role_without_finance_update(): void
    {
        // abogado tiene finance.view pero NO finance.update.
        $this->actingAs($this->userWithRole(UserRole::Abogado))
            ->post(route('invoices.store'), [
                'client_id' => $this->client->id,
                'lines' => $this->validLines(),
            ])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Update — replaces lines, recalculates totals, only on drafts
    // ---------------------------------------------------------------------

    public function test_update_replaces_lines_and_recalculates_totals(): void
    {
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'Vieja', 'quantity' => '1', 'unit_price' => '999',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '999',
        ]);

        $this->put(route('invoices.update', $invoice), [
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'notes' => 'actualizada',
            'lines' => [['description' => 'Nueva', 'quantity' => '3', 'unit_price' => '10', 'tax_rate' => '10', 'withholding_rate' => '0']],
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertCount(1, $invoice->lines);
        $this->assertSame('Nueva', $invoice->lines->first()->description);
        // base = 30, IVA 10% = 3, total = 33
        $this->assertSame('30.00', (string) $invoice->base_amount);
        $this->assertSame('3.00', (string) $invoice->vat_amount);
        $this->assertSame('33.00', (string) $invoice->total_amount);
        $this->assertSame('actualizada', $invoice->notes);
    }

    public function test_update_forbidden_on_issued_invoice_non_admin(): void
    {
        $contabilidad = $this->userWithRole(UserRole::Contabilidad);
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($contabilidad)
            ->put(route('invoices.update', $invoice), [
                'client_id' => $this->client->id,
                'lines' => $this->validLines(),
            ])->assertForbidden();
    }

    public function test_update_admin_blocked_on_issued_invoice_by_action(): void
    {
        // Regresión: el admin saltea InvoicePolicy (Gate::before), pero
        // UpdateInvoiceDraft revalida el estado defensivamente. Una factura
        // emitida NO debe poder reescribirse ni siquiera por admin
        // (integridad fiscal).
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        $original = (string) $invoice->total_amount;

        $this->put(route('invoices.update', $invoice), [
            'client_id' => $this->client->id,
            'lines' => $this->validLines(),
        ])->assertSessionHasErrors('status');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Emitida->value, $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status);
        $this->assertSame($original, (string) $invoice->total_amount);
    }

    public function test_update_validation_rejects_empty_lines(): void
    {
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);

        $this->put(route('invoices.update', $invoice), [
            'client_id' => $this->client->id,
            'lines' => [],
        ])->assertSessionHasErrors('lines');
    }

    // ---------------------------------------------------------------------
    // Issue — edge cases not covered elsewhere
    // ---------------------------------------------------------------------

    public function test_issue_fails_when_invoice_has_no_lines(): void
    {
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);

        $this->from(route('invoices.show', $invoice))
            ->post(route('invoices.issue', $invoice))
            ->assertSessionHasErrors('lines');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Borrador->value, $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status);
        $this->assertNull($invoice->invoice_number);
    }

    public function test_issue_assigns_number_and_transitions_to_emitida(): void
    {
        $invoice = Invoice::factory()->create([
            'client_id' => $this->client->id,
            'case_id' => $this->case->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'L', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->post(route('invoices.issue', $invoice))
            ->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Emitida->value, $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status);
        $this->assertNotNull($invoice->invoice_number);
        $this->assertNotNull($invoice->issued_at);
    }

    public function test_issue_forbidden_on_already_issued_invoice_for_non_admin(): void
    {
        // InvoicePolicy::issue exige status=borrador. Con contabilidad (no
        // admin) la policy se aplica y devuelve 403.
        $contabilidad = $this->userWithRole(UserRole::Contabilidad);
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'L', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->actingAs($contabilidad)
            ->post(route('invoices.issue', $invoice))
            ->assertForbidden();
    }

    public function test_issue_admin_bypasses_policy_but_action_blocks_non_draft(): void
    {
        // El admin saltea la policy (Gate::before), pero IssueInvoice
        // re-valida defensivamente y lanza ValidationException sobre `status`.
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'L', 'quantity' => '1', 'unit_price' => '100',
            'tax_rate' => '21', 'withholding_rate' => '0', 'line_total' => '100',
        ]);

        $this->from(route('invoices.show', $invoice))
            ->post(route('invoices.issue', $invoice))
            ->assertSessionHasErrors('status');
    }

    // ---------------------------------------------------------------------
    // Preview endpoint
    // ---------------------------------------------------------------------

    public function test_preview_returns_calculated_totals_without_persisting(): void
    {
        $response = $this->postJson(route('invoices.preview'), [
            'lines' => [['description' => 'X', 'quantity' => '2', 'unit_price' => '100', 'tax_rate' => '21', 'withholding_rate' => '15']],
        ]);

        $response->assertOk()
            ->assertJson([
                'base' => '200.00',
                'vat' => '42.00',
                'withholding' => '30.00',
                'total' => '212.00',
            ]);

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_preview_validation_rejects_empty_lines(): void
    {
        $this->postJson(route('invoices.preview'), ['lines' => []])
            ->assertStatus(422);
    }

    public function test_preview_forbidden_without_finance_update(): void
    {
        $this->actingAs($this->userWithRole(UserRole::SoloLectura))
            ->postJson(route('invoices.preview'), [
                'lines' => [['quantity' => '1', 'unit_price' => '100', 'tax_rate' => '0', 'withholding_rate' => '0']],
            ])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Finance dashboard
    // ---------------------------------------------------------------------

    public function test_finance_dashboard_renders_metrics(): void
    {
        $this->get(route('finance.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('finance/index')
                ->has('metrics')
                ->has('latestInvoices')
                ->has('latestPayments')
                ->has('pendingProvisions'));
    }

    public function test_finance_dashboard_forbidden_without_finance_view(): void
    {
        $this->actingAs($this->userWithRole(UserRole::ColaboradorExterno))
            ->get(route('finance.index'))
            ->assertForbidden();
    }

    public function test_finance_dashboard_aggregates_year_to_date_values(): void
    {
        $invoice = Invoice::factory()->issued()->create([
            'client_id' => $this->client->id,
            'status' => InvoiceStatus::Emitida->value,
            'issued_at' => now()->toDateString(),
            'total_amount' => '500.00',
            'created_by' => $this->admin->id,
        ]);
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->client->id,
            'invoice_id' => $invoice->id,
            'amount' => '200.00',
            'paid_at' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $this->get(route('finance.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('metrics.total_cobrado_ytd', '200.00')
                ->where('metrics.total_facturado_ytd', '500.00')
                // pendiente = 500 (emitida) - 200 (pagado de esa emitida) = 300
                ->where('metrics.total_pendiente', '300.00')
                ->has('latestInvoices', 1)
                ->has('latestPayments', 1));
    }
}
