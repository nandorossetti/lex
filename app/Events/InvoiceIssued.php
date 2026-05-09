<?php

namespace App\Events;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Disparado cuando una factura pasa de borrador a emitida (Fase 7).
 *
 * Listeners futuros (Fase 8): generación de PDF, sincronización con
 * asesoría, notificación al cliente. En Fase 7 no hay listeners.
 */
class InvoiceIssued
{
    use Dispatchable;

    public function __construct(
        public readonly Invoice $invoice,
        public readonly ?User $actor = null,
    ) {}
}
