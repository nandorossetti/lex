<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cálculo de saldo financiero por expediente (CLAUDE.md sec. 15).
 *
 * Fórmula:
 *   total_pendiente = max(0, total_facturado - total_cobrado)
 *   saldo_cliente   = total_cobrado + total_provisionado_recibido
 *                     - total_facturado - total_gastos
 */
class CaseBalanceCalculationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LegalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $this->case = LegalCase::factory()->create(['client_id' => $client->id]);
    }

    public function test_empty_case_has_all_zero_balances(): void
    {
        $balance = app(FinanceCalculator::class)->caseBalance($this->case);

        self::assertSame('0.00', $balance->totalCobrado);
        self::assertSame('0.00', $balance->totalProvisionadoRecibido);
        self::assertSame('0.00', $balance->totalGastos);
        self::assertSame('0.00', $balance->totalFacturado);
        self::assertSame('0.00', $balance->totalPendiente);
        self::assertSame('0.00', $balance->saldoCliente);
    }

    public function test_case_with_provisions_payments_expenses_and_invoices(): void
    {
        // Provisión recibida: 500.00.
        Provision::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'requested_amount' => '500.00',
            'received_amount' => '500.00',
            'created_by' => $this->admin->id,
        ]);

        // Pagos: 200.00 + 50.00.
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '200.00',
            'created_by' => $this->admin->id,
        ]);
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '50.00',
            'created_by' => $this->admin->id,
        ]);

        // Gastos: 75.50 + 24.50 = 100.00.
        Expense::factory()->create([
            'case_id' => $this->case->id,
            'amount' => '75.50',
            'created_by' => $this->admin->id,
        ]);
        Expense::factory()->create([
            'case_id' => $this->case->id,
            'amount' => '24.50',
            'created_by' => $this->admin->id,
        ]);

        // Factura emitida: total 300.00 (cuenta como facturado).
        Invoice::factory()->issued()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'total_amount' => '300.00',
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);

        // Borrador (no cuenta como facturado).
        Invoice::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'total_amount' => '999.99',
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);

        // Anulada (no cuenta).
        Invoice::factory()->issued()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'total_amount' => '500.00',
            'status' => InvoiceStatus::Anulada->value,
            'created_by' => $this->admin->id,
        ]);

        $balance = app(FinanceCalculator::class)->caseBalance($this->case);

        self::assertSame('250.00', $balance->totalCobrado);
        self::assertSame('500.00', $balance->totalProvisionadoRecibido);
        self::assertSame('100.00', $balance->totalGastos);
        self::assertSame('300.00', $balance->totalFacturado);
        // pendiente = max(0, 300 - 250) = 50.
        self::assertSame('50.00', $balance->totalPendiente);
        // saldo = (250 + 500) - (300 + 100) = 350.
        self::assertSame('350.00', $balance->saldoCliente);
    }

    public function test_pending_clamped_to_zero_when_overpaid(): void
    {
        Invoice::factory()->issued()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'total_amount' => '100.00',
            'status' => InvoiceStatus::Emitida->value,
            'created_by' => $this->admin->id,
        ]);
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '150.00',
            'created_by' => $this->admin->id,
        ]);

        $balance = app(FinanceCalculator::class)->caseBalance($this->case);

        self::assertSame('100.00', $balance->totalFacturado);
        self::assertSame('150.00', $balance->totalCobrado);
        self::assertSame('0.00', $balance->totalPendiente);
        // saldo = 150 - 100 = 50 (positivo: el cliente pagó de más).
        self::assertSame('50.00', $balance->saldoCliente);
    }

    public function test_soft_deleted_records_are_excluded(): void
    {
        $payment = Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);

        $balance = app(FinanceCalculator::class)->caseBalance($this->case);
        self::assertSame('100.00', $balance->totalCobrado);

        $payment->delete();

        $balance = app(FinanceCalculator::class)->caseBalance($this->case);
        self::assertSame('0.00', $balance->totalCobrado);
    }
}
