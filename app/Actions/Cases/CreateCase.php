<?php

namespace App\Actions\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Events\CaseCreated;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Cases\CaseNumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Acción de dominio: crear un expediente.
 *
 * Reglas:
 *  - El número se genera de forma transaccional con CaseNumberGenerator.
 *  - Si el payload no trae `confidentiality_level`, hereda
 *    `clients.default_confidentiality_level` (sec. 7.4 + sec. 7.2 CLAUDE.md).
 *  - `legal_area`, `status`, `priority` y `confidentiality_level` se
 *    normalizan a sus enums.
 *  - `created_by` y `updated_by` se rellenan con el actor.
 *  - Dispara `CaseCreated` para listeners futuros (Fase 6: recordatorios).
 */
class CreateCase
{
    public function __construct(private readonly CaseNumberGenerator $numberGenerator) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(array $payload, ?User $user = null): LegalCase
    {
        $client = Client::query()->findOrFail($payload['client_id']);

        // Herencia de confidencialidad cuando no se especifica.
        if (empty($payload['confidentiality_level'])) {
            $inherited = $client->default_confidentiality_level;
            $payload['confidentiality_level'] = $inherited !== null && $inherited !== ''
                ? $inherited
                : ConfidentialityLevel::Normal->value;
        }

        $payload['status'] = $payload['status'] ?? CaseStatus::Abierto->value;
        $payload['priority'] = $payload['priority'] ?? CasePriority::Normal->value;
        $payload['legal_area'] = $payload['legal_area'] ?? LegalArea::Otro->value;

        $payload['created_by'] = $user?->getKey();
        $payload['updated_by'] = $user?->getKey();

        // Si el caso es especialmente_protegido, hashea la contraseña que
        // venga en `access_password` y la guarda en `access_password_hash`.
        // El form request ya validó que la contraseña existe y cumple los
        // requisitos mínimos (min:8, confirmed) cuando es obligatoria.
        $accessPassword = $payload['access_password'] ?? null;
        unset($payload['access_password'], $payload['access_password_confirmation']);

        if (
            $payload['confidentiality_level'] === ConfidentialityLevel::EspecialmenteProtegido->value
            && is_string($accessPassword)
            && $accessPassword !== ''
        ) {
            $payload['access_password_hash'] = Hash::make($accessPassword);
        }

        return DB::transaction(function () use ($payload, $user) {
            $payload['number'] = $this->numberGenerator->next();

            /** @var LegalCase $case */
            $case = LegalCase::query()->create($payload);

            event(new CaseCreated($case, $user));

            return $case->refresh();
        });
    }
}
