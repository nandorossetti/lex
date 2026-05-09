<?php

namespace App\Events;

use App\Models\Provision;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Disparado cuando se registra la recepción (parcial o total) de una
 * provisión de fondos (Fase 7). Sin listeners en MVP.
 */
class ProvisionReceived
{
    use Dispatchable;

    public function __construct(
        public readonly Provision $provision,
        public readonly ?User $actor = null,
    ) {}
}
