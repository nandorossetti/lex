<?php

namespace App\Events;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Disparado al registrar un pago (Fase 7). Sin listeners en MVP.
 */
class PaymentRecorded
{
    use Dispatchable;

    public function __construct(
        public readonly Payment $payment,
        public readonly ?User $actor = null,
    ) {}
}
