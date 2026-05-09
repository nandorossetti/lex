<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;

/**
 * Política de autorización para Invoice (CLAUDE.md sec. 10).
 *
 *  - viewAny/view: `finance.view`. Si la factura tiene `case_id`, además
 *    se exige acceso al caso (un abogado no debería ver facturas de
 *    expedientes ajenos).
 *  - create/update: `finance.update` (admin/dirección/contabilidad).
 *  - issue: `finance.issueInvoice`. Solo desde estado `borrador`.
 *  - cancel: `finance.cancelInvoice` (admin/dirección).
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->can('finance.view')) {
            return false;
        }

        $case = $invoice->case;

        if ($case === null) {
            return true;
        }

        return $user->can('view', $case);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.update');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        // Sólo borradores son editables.
        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        return $status === InvoiceStatus::Borrador;
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        return $status === InvoiceStatus::Borrador;
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        if (! $user->can('finance.issueInvoice')) {
            return false;
        }

        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        return $status === InvoiceStatus::Borrador;
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        if (! $user->can('finance.cancelInvoice')) {
            return false;
        }

        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        return $status !== InvoiceStatus::Anulada;
    }
}
