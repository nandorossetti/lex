<?php

namespace App\Actions\Finance;

use App\Enums\ProvisionStatus;
use App\Events\ProvisionReceived;
use App\Models\Provision;
use App\Models\User;
use App\Support\Money;

/**
 * Actualiza una provisión existente recalculando su estado a partir de
 * `requested_amount` y `received_amount` (Fase 7).
 *
 * Si el campo `status` viene en el payload con un valor terminal
 * (cancelada/devuelta/aplicada), prevalece sobre la heurística automática.
 */
class UpdateProvision
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(Provision $provision, array $payload, User $user): Provision
    {
        $previousReceived = (string) $provision->received_amount;

        $requested = isset($payload['requested_amount'])
            ? Money::normalize((string) $payload['requested_amount'])
            : (string) $provision->requested_amount;

        $received = array_key_exists('received_amount', $payload)
            ? Money::normalize((string) $payload['received_amount'])
            : (string) $provision->received_amount;

        $explicitStatus = isset($payload['status']) ? ProvisionStatus::tryFrom((string) $payload['status']) : null;
        $status = $explicitStatus !== null && in_array($explicitStatus, [
            ProvisionStatus::Cancelada,
            ProvisionStatus::Devuelta,
            ProvisionStatus::Aplicada,
        ], true)
            ? $explicitStatus
            : $this->resolveStatus($requested, $received);

        $provision->fill([
            'requested_amount' => $requested,
            'received_amount' => $received,
            'requested_at' => $payload['requested_at'] ?? $provision->requested_at,
            'received_at' => array_key_exists('received_at', $payload) ? $payload['received_at'] : $provision->received_at,
            'concept' => $payload['concept'] ?? $provision->concept,
            'status' => $status->value,
            'payment_method' => array_key_exists('payment_method', $payload) ? $payload['payment_method'] : $provision->payment_method,
            'document_id' => array_key_exists('document_id', $payload) ? $payload['document_id'] : $provision->document_id,
            'notes' => array_key_exists('notes', $payload) ? $payload['notes'] : $provision->notes,
        ]);

        $provision->save();

        // Si el received subió respecto al previo, dispara el evento.
        if (Money::cmp($received, $previousReceived) > 0) {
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
