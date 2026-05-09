<?php

namespace Tests\Feature\Finance;

use App\Enums\AuditAction;
use App\Enums\ExpenseType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de auditoría financiera (CLAUDE.md sec. 11).
 *
 * Verifica que cada acción genera audit log y que los campos sensibles
 * (`notes`, `payer_name`) no se duplican.
 */
class FinanceAuditTrailTest extends TestCase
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
        $this->actingAs($this->admin);

        $client = Client::factory()->create();
        $this->case = LegalCase::factory()->create(['client_id' => $client->id]);
    }

    public function test_provision_creation_logs_audit_with_redacted_notes(): void
    {
        AuditLog::query()->where('action', 'like', 'provision.%')->delete();

        $this->post(route('provisions.store', $this->case), [
            'requested_amount' => '500.00',
            'concept' => 'Provisión inicial',
            'requested_at' => '2026-05-09',
            'notes' => 'Información sensible interna que NO debe aparecer en logs',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::ProvisionCreated->value)
            ->latest('id')
            ->first();

        self::assertNotNull($log);
        // El whitelist de `created_log_keys` permite status/payment_method,
        // pero NO notes.
        $newValues = $log->new_values ?? [];
        self::assertArrayNotHasKey('notes', $newValues);
    }

    public function test_payment_creation_logs_audit_with_redacted_payer_name(): void
    {
        AuditLog::query()->where('action', 'like', 'payment.%')->delete();

        $this->post(route('payments.store', $this->case), [
            'amount' => '100.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'payer_name' => 'Juan Pérez García',
            'notes' => 'Notas internas',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::PaymentCreated->value)
            ->latest('id')
            ->first();

        self::assertNotNull($log);
        $newValues = $log->new_values ?? [];
        self::assertArrayNotHasKey('payer_name', $newValues);
        self::assertArrayNotHasKey('notes', $newValues);
        // payment_method sí va en created_log_keys.
        self::assertArrayHasKey('payment_method', $newValues);
    }

    public function test_payment_deletion_logs_audit(): void
    {
        $payment = Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);

        AuditLog::query()->where('action', AuditAction::PaymentDeleted->value)->delete();

        $this->delete(route('payments.destroy', $payment));

        $log = AuditLog::query()
            ->where('action', AuditAction::PaymentDeleted->value)
            ->where('entity_id', $payment->id)
            ->first();

        self::assertNotNull($log);
        // Old values del soft-delete no deben contener notes/payer_name.
        $oldValues = $log->old_values ?? [];
        self::assertArrayNotHasKey('notes', $oldValues);
        self::assertArrayNotHasKey('payer_name', $oldValues);
    }

    public function test_expense_creation_logs_audit(): void
    {
        AuditLog::query()->where('action', 'like', 'expense.%')->delete();

        $this->post(route('expenses.store', $this->case), [
            'amount' => '50.00',
            'expense_type' => ExpenseType::Suplidos->value,
            'expense_date' => '2026-05-09',
            'concept' => 'Tasa de procurador',
            'notes' => 'Privadas',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::ExpenseCreated->value)
            ->latest('id')
            ->first();

        self::assertNotNull($log);
        $newValues = $log->new_values ?? [];
        self::assertArrayNotHasKey('notes', $newValues);
        self::assertSame(ExpenseType::Suplidos->value, $newValues['expense_type'] ?? null);
    }

    public function test_invoice_issued_creates_specific_audit_action(): void
    {
        $client = $this->case->client;
        $invoice = Invoice::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $client->id,
            'status' => InvoiceStatus::Borrador->value,
            'total_amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);
        $invoice->lines()->create([
            'description' => 'Honorarios',
            'quantity' => '1',
            'unit_price' => '100',
            'tax_rate' => '21',
            'withholding_rate' => '0',
            'line_total' => '100',
        ]);

        AuditLog::query()->where('action', AuditAction::InvoiceIssued->value)->delete();

        $this->post(route('invoices.issue', $invoice));

        $log = AuditLog::query()
            ->where('action', AuditAction::InvoiceIssued->value)
            ->where('entity_id', $invoice->id)
            ->first();

        self::assertNotNull($log);
        self::assertSame(InvoiceStatus::Emitida->value, $log->new_values['status'] ?? null);
    }
}
