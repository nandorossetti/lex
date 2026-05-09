<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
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
 * Validaciones de pago vinculado a factura (Fase 7).
 *
 *  - Pago no puede exceder `(invoice.total_amount - SUM(payments))`.
 *  - Pago no puede asociarse a factura anulada.
 *  - Pago no puede asociarse a factura en borrador.
 *  - Pago a factura de otro cliente → 422.
 */
class PaymentInvoiceLinkValidationTest extends TestCase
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

    public function test_payment_exceeding_invoice_total_is_rejected(): void
    {
        // Ya hay pago de 60: queda saldo 40. Intentar 50 debe rechazarse.
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'invoice_id' => $this->invoice->id,
            'amount' => '60.00',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '50.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $this->invoice->id,
        ]);

        $response->assertSessionHasErrors('invoice_id');
    }

    public function test_payment_exactly_completing_invoice_is_accepted(): void
    {
        Payment::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'invoice_id' => $this->invoice->id,
            'amount' => '60.00',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '40.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $this->invoice->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->invoice->refresh();
        self::assertSame(InvoiceStatus::Cobrada, $this->invoice->status);
    }

    public function test_payment_to_cancelled_invoice_is_rejected(): void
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

    public function test_payment_to_draft_invoice_is_rejected(): void
    {
        $draft = Invoice::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'status' => InvoiceStatus::Borrador->value,
            'total_amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '50.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $draft->id,
        ]);

        $response->assertSessionHasErrors('invoice_id');
    }

    public function test_payment_to_invoice_of_other_client_is_rejected(): void
    {
        $otherClient = Client::factory()->create();
        $otherInvoice = Invoice::factory()->issued()->create([
            'client_id' => $otherClient->id,
            'status' => InvoiceStatus::Emitida->value,
            'total_amount' => '100.00',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '50.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $otherInvoice->id,
        ]);

        $response->assertSessionHasErrors('invoice_id');
    }

    public function test_payment_with_negative_amount_is_rejected(): void
    {
        $response = $this->post(route('payments.store', $this->case), [
            'amount' => '-10.00',
            'paid_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
        ]);

        $response->assertSessionHasErrors('amount');
    }
}
