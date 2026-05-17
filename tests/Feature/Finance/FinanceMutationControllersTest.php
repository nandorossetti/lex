<?php

namespace Tests\Feature\Finance;

use App\Enums\AuditAction;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Expense;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de los controladores de mutación financiera no cubiertos:
 *  - Finance\Expenses\DestroyController
 *  - Finance\Provisions\DestroyController
 *  - Finance\Payments\UpdateController (+ UpdatePaymentRequest)
 *
 * Verifica: éxito con permiso, denegación sin permiso (403), validación y
 * auditoría automática (trait Auditable graba expense.deleted /
 * provision.deleted / payment.updated).
 */
class FinanceMutationControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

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

    // ---- Expense destroy --------------------------------------------------

    public function test_admin_can_delete_expense_and_it_is_audited(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $case = $this->makeCase();
        $expense = Expense::factory()->create([
            'case_id' => $case->id,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('cases.show', $case->id));

        $this->assertSoftDeleted('expenses', ['id' => $expense->id]);

        // AuditAction::ExpenseDeleted ('expense.deleted') es type-safe y
        // tiene label legible.
        $this->assertSame('Gasto eliminado', AuditAction::ExpenseDeleted->label());
        $log = AuditLog::query()
            ->where('action', AuditAction::ExpenseDeleted->value)
            ->where('entity_id', $expense->id)
            ->first();
        self::assertNotNull($log, 'El borrado de gasto debe auditarse');
        // PII no debe filtrarse al log.
        self::assertArrayNotHasKey('notes', $log->old_values ?? []);
    }

    public function test_solo_lectura_cannot_delete_expense(): void
    {
        $user = $this->userWithRole(UserRole::SoloLectura);
        $case = $this->makeCase();
        $expense = Expense::factory()->create(['case_id' => $case->id]);

        $this->actingAs($user)
            ->delete(route('expenses.destroy', $expense))
            ->assertForbidden();

        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'deleted_at' => null]);
    }

    public function test_abogado_not_responsible_cannot_delete_expense(): void
    {
        // Abogado tiene finance.view pero NO finance.update → 403.
        $abogado = $this->userWithRole(UserRole::Abogado);
        $case = $this->makeCase();
        $expense = Expense::factory()->create(['case_id' => $case->id]);

        $this->actingAs($abogado)
            ->delete(route('expenses.destroy', $expense))
            ->assertForbidden();
    }

    // ---- Provision destroy ------------------------------------------------

    public function test_contabilidad_can_delete_provision_and_it_is_audited(): void
    {
        $user = $this->userWithRole(UserRole::Contabilidad);
        $case = $this->makeCase();
        $provision = Provision::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->delete(route('provisions.destroy', $provision))
            ->assertRedirect(route('cases.show', $case->id));

        $this->assertSoftDeleted('provisions', ['id' => $provision->id]);

        // AuditAction::ProvisionDeleted ('provision.deleted'), type-safe.
        self::assertSame('Provisión anulada', AuditAction::ProvisionDeleted->label());
        self::assertNotNull(
            AuditLog::query()
                ->where('action', AuditAction::ProvisionDeleted->value)
                ->where('entity_id', $provision->id)
                ->first(),
            'El borrado de provisión debe auditarse'
        );
    }

    public function test_colaborador_externo_cannot_delete_provision(): void
    {
        $user = $this->userWithRole(UserRole::ColaboradorExterno);
        $case = $this->makeCase();
        $provision = Provision::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
        ]);

        $this->actingAs($user)
            ->delete(route('provisions.destroy', $provision))
            ->assertForbidden();
    }

    // ---- Payment update ---------------------------------------------------

    public function test_admin_can_update_payment_and_it_is_audited(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $case = $this->makeCase();
        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
            'amount' => '100.00',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('payments.update', $payment), [
                'amount' => '250.50',
                'paid_at' => '2026-05-10',
                'payment_method' => PaymentMethod::Efectivo->value,
                'concept' => 'Corrección importe',
            ])
            ->assertRedirect(route('cases.show', $case->id));

        $payment->refresh();
        self::assertSame('250.50', (string) $payment->amount);
        self::assertSame(PaymentMethod::Efectivo, $payment->payment_method);

        self::assertNotNull(
            AuditLog::query()
                ->where('action', AuditAction::PaymentUpdated->value)
                ->where('entity_id', $payment->id)
                ->first()
        );
    }

    public function test_payment_update_rejects_invalid_amount(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $case = $this->makeCase();
        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
            'amount' => '100.00',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('payments.update', $payment), [
                'amount' => '-5',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'amount' => '100.00',
        ]);
    }

    public function test_payment_update_rejects_more_than_two_decimals(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $case = $this->makeCase();
        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('payments.update', $payment), [
                'amount' => '10.999',
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_payment_update_rejects_invalid_payment_method_enum(): void
    {
        $admin = $this->userWithRole(UserRole::Admin);
        $case = $this->makeCase();
        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('payments.update', $payment), [
                'payment_method' => 'bitcoin',
            ])
            ->assertSessionHasErrors('payment_method');
    }

    public function test_abogado_cannot_update_payment(): void
    {
        // finance.view sí, finance.update no → UpdatePaymentRequest::authorize false.
        $abogado = $this->userWithRole(UserRole::Abogado);
        $case = $this->makeCase();
        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'client_id' => $case->client_id,
        ]);

        $this->actingAs($abogado)
            ->put(route('payments.update', $payment), ['amount' => '999.00'])
            ->assertForbidden();
    }
}
