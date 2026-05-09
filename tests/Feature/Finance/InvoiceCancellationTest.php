<?php

namespace Tests\Feature\Finance;

use App\Enums\AuditAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Anulación de facturas (Fase 7).
 *
 *  - Una factura emitida puede anularse → status='anulada'.
 *  - El audit log registra la anulación.
 *  - Una factura anulada no acepta nuevos pagos.
 *  - No se puede anular una factura ya anulada.
 */
class InvoiceCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LegalCase $case;

    private Invoice $invoice;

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

        $this->invoice = Invoice::factory()->issued()->create([
            'case_id' => $this->case->id,
            'client_id' => $client->id,
            'status' => InvoiceStatus::Emitida->value,
            'total_amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_issued_invoice_can_be_cancelled(): void
    {
        $response = $this->post(route('invoices.cancel', $this->invoice), [
            'reason' => 'Error en cliente',
        ]);

        $response->assertRedirect(route('invoices.show', $this->invoice));

        $this->invoice->refresh();
        self::assertSame(InvoiceStatus::Anulada, $this->invoice->status);
    }

    public function test_cancel_creates_audit_log(): void
    {
        $this->post(route('invoices.cancel', $this->invoice), [
            'reason' => 'Doble facturación',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::InvoiceCancelled->value)
            ->where('entity_id', $this->invoice->id)
            ->latest('id')
            ->first();

        self::assertNotNull($log);
        self::assertSame(InvoiceStatus::Anulada->value, $log->new_values['status'] ?? null);
        self::assertSame('Doble facturación', $log->metadata['reason'] ?? null);
    }

    public function test_already_cancelled_invoice_cannot_be_cancelled_again(): void
    {
        $this->invoice->update(['status' => InvoiceStatus::Anulada->value]);

        // Admin pasa Gate::before; la acción rechaza con 422 al detectar el
        // estado terminal. Para roles no-admin, la policy devuelve false
        // y bloquea con 403 (cubierto en FinancialAuthorizationTest).
        $response = $this->post(route('invoices.cancel', $this->invoice));

        $response->assertSessionHasErrors('status');
        $this->invoice->refresh();
        self::assertSame(InvoiceStatus::Anulada, $this->invoice->status);
    }

    public function test_cancelled_invoice_rejects_new_payments(): void
    {
        $this->invoice->update(['status' => InvoiceStatus::Anulada->value]);

        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '50.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $this->invoice->id,
        ]);

        $response->assertSessionHasErrors('invoice_id');
    }

    public function test_draft_invoice_can_be_cancelled(): void
    {
        $client = Client::factory()->create();
        $draft = Invoice::factory()->create([
            'client_id' => $client->id,
            'status' => InvoiceStatus::Borrador->value,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->post(route('invoices.cancel', $draft));

        $response->assertRedirect();
        $draft->refresh();
        self::assertSame(InvoiceStatus::Anulada, $draft->status);
    }
}
