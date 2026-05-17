<?php

namespace Tests\Unit\Policies;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Policies\ExpensePolicy;
use App\Policies\InvoicePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProvisionPolicy;

/**
 * Cobertura de las Policies financieras. Vector doble: permiso `finance.*`
 * + acceso al caso (CasePolicy::view delegado vía $user->can('view', $case)).
 */
class FinancePoliciesTest extends PolicyTestCase
{
    // ---------------- ProvisionPolicy ----------------

    public function test_provision_view_requires_finance_view_and_case_access(): void
    {
        $policy = new ProvisionPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $colaborador = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $case = LegalCase::factory()->create();
        $provision = Provision::factory()->create(['case_id' => $case->id]);

        self::assertTrue($policy->viewAny($contabilidad));
        self::assertTrue($policy->view($contabilidad, $provision));

        // colaborador_externo no tiene finance.view.
        self::assertFalse($policy->viewAny($colaborador));
        self::assertFalse($policy->view($colaborador, $provision));
    }

    public function test_provision_view_false_when_no_case(): void
    {
        $policy = new ProvisionPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        // OBS: provisions.case_id es NOT NULL en BD; el branch `$case===null`
        // de la policy sólo es alcanzable con un modelo en memoria (make()).
        $provision = Provision::factory()->make(['case_id' => null]);

        self::assertFalse($policy->view($contabilidad, $provision));
    }

    public function test_abogado_cannot_see_provision_of_a_case_not_his(): void
    {
        $policy = new ProvisionPolicy;
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);
        $provision = Provision::factory()->create(['case_id' => $foreignCase->id]);

        // Abogado tiene finance.view pero no es responsable → CasePolicy::view bloquea.
        self::assertFalse($policy->view($abogado, $provision));

        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $ownProvision = Provision::factory()->create(['case_id' => $ownCase->id]);
        self::assertTrue($policy->view($abogado, $ownProvision));
    }

    public function test_provision_mutations_require_finance_update(): void
    {
        $policy = new ProvisionPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $provision = Provision::factory()->create(['case_id' => $case->id]);

        self::assertTrue($policy->create($contabilidad, $case));
        self::assertTrue($policy->create($contabilidad)); // sin caso
        self::assertTrue($policy->update($contabilidad, $provision));
        self::assertTrue($policy->delete($contabilidad, $provision));

        // Abogado solo tiene finance.view, no finance.update.
        self::assertFalse($policy->create($abogado, $case));
        self::assertFalse($policy->update($abogado, $provision));
        self::assertFalse($policy->delete($abogado, $provision));
    }

    public function test_provision_update_false_when_no_case(): void
    {
        $policy = new ProvisionPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $provision = Provision::factory()->make(['case_id' => null]);

        self::assertFalse($policy->update($contabilidad, $provision));
    }

    // ---------------- ExpensePolicy ----------------

    public function test_expense_view_and_mutations(): void
    {
        $policy = new ExpensePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $colaborador = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $case = LegalCase::factory()->create();
        $expense = Expense::factory()->create(['case_id' => $case->id]);

        self::assertTrue($policy->viewAny($contabilidad));
        self::assertTrue($policy->view($contabilidad, $expense));
        self::assertTrue($policy->create($contabilidad, $case));
        self::assertTrue($policy->create($contabilidad));
        self::assertTrue($policy->update($contabilidad, $expense));
        self::assertTrue($policy->delete($contabilidad, $expense));

        self::assertFalse($policy->viewAny($colaborador));
        self::assertFalse($policy->view($colaborador, $expense));
        self::assertFalse($policy->create($colaborador, $case));
        self::assertFalse($policy->update($colaborador, $expense));
    }

    public function test_expense_view_and_update_false_when_no_case(): void
    {
        $policy = new ExpensePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        // OBS: expenses.case_id es NOT NULL en BD; branch sólo alcanzable
        // con modelo en memoria (make()).
        $expense = Expense::factory()->make(['case_id' => null]);

        self::assertFalse($policy->view($contabilidad, $expense));
        self::assertFalse($policy->update($contabilidad, $expense));
    }

    // ---------------- PaymentPolicy ----------------

    public function test_payment_view_allows_global_client_payments(): void
    {
        $policy = new PaymentPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $globalPayment = Payment::factory()->create(['case_id' => null]);
        self::assertTrue($policy->viewAny($contabilidad));
        self::assertTrue($policy->view($contabilidad, $globalPayment));

        $case = LegalCase::factory()->create();
        $casePayment = Payment::factory()->create(['case_id' => $case->id]);
        self::assertTrue($policy->view($contabilidad, $casePayment));
    }

    public function test_payment_mutations_require_finance_update_and_case_access(): void
    {
        $policy = new PaymentPolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $globalPayment = Payment::factory()->create(['case_id' => null]);
        self::assertTrue($policy->create($contabilidad));
        self::assertTrue($policy->update($contabilidad, $globalPayment));
        self::assertTrue($policy->delete($contabilidad, $globalPayment));

        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $casePayment = Payment::factory()->create(['case_id' => $case->id]);
        self::assertTrue($policy->create($contabilidad, $case));

        self::assertFalse($policy->create($abogado));
        self::assertFalse($policy->update($abogado, $casePayment));
        self::assertFalse($policy->delete($abogado, $globalPayment));
    }

    public function test_payment_view_blocked_for_role_without_finance_view(): void
    {
        $policy = new PaymentPolicy;
        $colaborador = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $payment = Payment::factory()->create(['case_id' => null]);

        self::assertFalse($policy->viewAny($colaborador));
        self::assertFalse($policy->view($colaborador, $payment));
    }

    // ---------------- InvoicePolicy ----------------

    public function test_invoice_view_requires_finance_view_and_case_access(): void
    {
        $policy = new InvoicePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $globalInvoice = Invoice::factory()->create(['case_id' => null]);
        self::assertTrue($policy->viewAny($contabilidad));
        self::assertTrue($policy->view($contabilidad, $globalInvoice));

        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);
        $invoice = Invoice::factory()->create([
            'case_id' => $foreignCase->id,
            'client_id' => $foreignCase->client_id,
        ]);
        self::assertFalse($policy->view($abogado, $invoice));
    }

    public function test_invoice_create_requires_finance_update(): void
    {
        $policy = new InvoicePolicy;
        self::assertTrue($policy->create($this->userWithRole(UserRole::Contabilidad->value)));
        self::assertFalse($policy->create($this->userWithRole(UserRole::Abogado->value)));
    }

    public function test_invoice_update_and_delete_only_on_drafts(): void
    {
        $policy = new InvoicePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $draft = Invoice::factory()->create([
            'case_id' => null,
            'status' => InvoiceStatus::Borrador->value,
        ]);
        $issued = Invoice::factory()->create([
            'case_id' => null,
            'status' => InvoiceStatus::Emitida->value,
        ]);

        self::assertTrue($policy->update($contabilidad, $draft));
        self::assertTrue($policy->delete($contabilidad, $draft));
        self::assertFalse($policy->update($contabilidad, $issued));
        self::assertFalse($policy->delete($contabilidad, $issued));

        // Sin finance.update.
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        self::assertFalse($policy->update($abogado, $draft));
        self::assertFalse($policy->delete($abogado, $draft));
    }

    public function test_invoice_issue_only_from_draft(): void
    {
        $policy = new InvoicePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $draft = Invoice::factory()->create(['case_id' => null, 'status' => InvoiceStatus::Borrador->value]);
        $cobrada = Invoice::factory()->create(['case_id' => null, 'status' => InvoiceStatus::Cobrada->value]);

        self::assertTrue($policy->issue($contabilidad, $draft));
        self::assertFalse($policy->issue($contabilidad, $cobrada));

        $abogado = $this->userWithRole(UserRole::Abogado->value);
        self::assertFalse($policy->issue($abogado, $draft));
    }

    public function test_invoice_cancel_unless_already_cancelled(): void
    {
        $policy = new InvoicePolicy;
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $issued = Invoice::factory()->create(['case_id' => null, 'status' => InvoiceStatus::Emitida->value]);
        $cancelled = Invoice::factory()->create(['case_id' => null, 'status' => InvoiceStatus::Anulada->value]);

        self::assertTrue($policy->cancel($contabilidad, $issued));
        self::assertFalse($policy->cancel($contabilidad, $cancelled));

        $abogado = $this->userWithRole(UserRole::Abogado->value);
        self::assertFalse($policy->cancel($abogado, $issued));
    }
}
