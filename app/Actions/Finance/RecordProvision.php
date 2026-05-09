<?php

namespace App\Actions\Finance;

use App\Enums\ProvisionStatus;
use App\Events\ProvisionReceived;
use App\Models\LegalCase;
use App\Models\Provision;
use App\Models\User;
use App\Support\Money;

/**
 * Acción de dominio: registrar una nueva provisión de fondos (Fase 7).
 *
 * Reglas:
 *  - El `client_id` se ignora del payload y se toma del caso (defensa
 *    frente a manipulación del cliente).
 *  - El estado inicial deriva de los importes:
 *      received >= requested  → recibida
 *      received > 0           → parcialmente_recibida
 *      received == 0          → solicitada
 *  - Si llega con `received_amount > 0`, se dispara ProvisionReceived.
 */
class RecordProvision
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, User $user): Provision
    {
        $requested = Money::normalize((string) ($payload['requested_amount'] ?? '0'));
        $received = Money::normalize((string) ($payload['received_amount'] ?? '0'));

        $status = $this->resolveStatus($requested, $received);

        $provision = Provision::query()->create([
            'case_id' => $case->getKey(),
            'client_id' => $case->client_id,
            'requested_amount' => $requested,
            'received_amount' => $received,
            'requested_at' => $payload['requested_at'] ?? now()->toDateString(),
            'received_at' => $payload['received_at'] ?? null,
            'concept' => $payload['concept'],
            'status' => $status->value,
            'payment_method' => $payload['payment_method'] ?? null,
            'document_id' => $payload['document_id'] ?? null,
            'notes' => $payload['notes'] ?? null,
            'created_by' => $user->getKey(),
        ]);

        if (Money::cmp($received, '0') > 0) {
            event(new ProvisionReceived($provision, $user));
        }

        return $provision->refresh();
    }

    private function resolveStatus(string $requested, string $received): ProvisionStatus
    {
        if (Money::cmp($received, '0') <= 0) {
            return ProvisionStatus::Solicitada;
        }

        if (Money::cmp($received, $requested) >= 0) {
            return ProvisionStatus::Recibida;
        }

        return ProvisionStatus::ParcialmenteRecibida;
    }
}
