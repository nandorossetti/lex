<?php

namespace App\Actions\Cases;

use App\Enums\AuditAction;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Actualiza un expediente. Si el payload incluye `status` y es distinto del
 * actual, delega en ChangeCaseStatus para registrar la transición y validar
 * la máquina de estados.
 *
 * Para `access_password`: si el caso es (o pasa a ser) especialmente
 * protegido y se proporciona una contraseña válida, se hashea y se
 * persiste en `access_password_hash`. La acción se audita como
 * `case.access_password_set`.
 */
class UpdateCase
{
    public function __construct(private readonly ChangeCaseStatus $changeStatus) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, ?User $user = null): LegalCase
    {
        return DB::transaction(function () use ($case, $payload, $user) {
            $newStatusValue = $payload['status'] ?? null;
            unset($payload['status'], $payload['number'], $payload['client_id']);

            $accessPassword = $payload['access_password'] ?? null;
            unset(
                $payload['access_password'],
                $payload['access_password_confirmation'],
            );

            $payload['updated_by'] = $user?->getKey();

            $case->fill($payload);
            if ($case->isDirty()) {
                $case->save();
            }

            // Hash de la contraseña tras el save: garantiza que el
            // confidentiality_level del caso ya está actualizado y podemos
            // decidir si la password aplica.
            $passwordSet = false;
            if (
                is_string($accessPassword)
                && $accessPassword !== ''
                && $case->confidentiality_level === ConfidentialityLevel::EspecialmenteProtegido
            ) {
                $case->access_password_hash = Hash::make($accessPassword);
                $case->save();
                $passwordSet = true;
            }

            if ($passwordSet) {
                app(AuditLogger::class)->record(
                    AuditAction::CaseAccessPasswordSet,
                    $case,
                    [],
                    [],
                    ['case_id' => $case->getKey()],
                    $user?->getKey(),
                );
            }

            if ($newStatusValue !== null) {
                $next = $newStatusValue instanceof CaseStatus
                    ? $newStatusValue
                    : CaseStatus::from((string) $newStatusValue);

                $current = $case->status instanceof CaseStatus
                    ? $case->status
                    : CaseStatus::from((string) $case->status);

                if ($next !== $current) {
                    ($this->changeStatus)($case, $next, $user);
                }
            }

            return $case->refresh();
        });
    }
}
