<?php

namespace App\Actions\Cases;

use App\Enums\CaseStatus;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Actualiza un expediente. Si el payload incluye `status` y es distinto del
 * actual, delega en ChangeCaseStatus para registrar la transición y validar
 * la máquina de estados.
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

            $payload['updated_by'] = $user?->getKey();

            $case->fill($payload);
            if ($case->isDirty()) {
                $case->save();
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
