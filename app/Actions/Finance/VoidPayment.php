<?php

namespace App\Actions\Finance;

use App\Models\Payment;
use App\Models\User;

/**
 * Anula (soft-delete) un pago (Fase 7). El registro persiste en la tabla
 * con `deleted_at` para auditoría/forensics; las sumas SQL ya filtran por
 * `whereNull('deleted_at')`.
 */
class VoidPayment
{
    public function __invoke(Payment $payment, User $user): void
    {
        // El trait Auditable graba `payment.deleted` con valores antiguos.
        $payment->delete();
    }
}
