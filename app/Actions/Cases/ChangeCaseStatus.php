<?php

namespace App\Actions\Cases;

use App\Enums\AuditAction;
use App\Enums\CaseStatus;
use App\Events\CaseStatusChanged;
use App\Exceptions\InvalidStatusTransition;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Cambia el estado de un expediente respetando la máquina de estados
 * (CaseStatus::canTransitionTo) y registra `case.status_changed` en el log
 * de auditoría con `old.status` / `new.status`.
 */
class ChangeCaseStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(LegalCase $case, CaseStatus $next, ?User $user = null): LegalCase
    {
        $current = $case->status instanceof CaseStatus
            ? $case->status
            : CaseStatus::from((string) $case->status);

        if ($current === $next) {
            return $case;
        }

        if (! $current->canTransitionTo($next)) {
            throw new InvalidStatusTransition($current, $next);
        }

        DB::transaction(function () use ($case, $current, $next, $user) {
            // Forzamos que el observer de Auditable NO duplique el log
            // (el cambio de status genera su propio audit explícito):
            $case->forceFill([
                'status' => $next->value,
                'updated_by' => $user?->getKey() ?? $case->updated_by,
            ])->saveQuietly();

            $this->audit->record(
                AuditAction::CaseStatusChanged,
                $case,
                ['status' => $current->value],
                ['status' => $next->value],
                ['old_status' => $current->value, 'new_status' => $next->value],
                $user?->getKey(),
            );

            event(new CaseStatusChanged($case, $current, $next, $user));
        });

        return $case->refresh();
    }
}
