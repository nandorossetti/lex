<?php

namespace App\Actions\Cases;

use App\Enums\AuditAction;
use App\Enums\CaseStatus;
use App\Events\CaseArchived;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Archiva un expediente: cambia status → archivado, fija `archived_at` y
 * registra `case.archived` con la `reason` aportada por el actor.
 */
class ArchiveCase
{
    public function __construct(
        private readonly ChangeCaseStatus $changeStatus,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(LegalCase $case, string $reason, ?User $user = null): LegalCase
    {
        return DB::transaction(function () use ($case, $reason, $user) {
            $current = $case->status instanceof CaseStatus
                ? $case->status
                : CaseStatus::from((string) $case->status);

            if ($current !== CaseStatus::Archivado) {
                ($this->changeStatus)($case, CaseStatus::Archivado, $user);
            }

            $case->forceFill([
                'archived_at' => now(),
                'updated_by' => $user?->getKey() ?? $case->updated_by,
            ])->saveQuietly();

            $this->audit->record(
                AuditAction::CaseArchived,
                $case,
                [],
                ['archived_at' => optional($case->archived_at)->toIso8601String()],
                ['reason' => $reason],
                $user?->getKey(),
            );

            event(new CaseArchived($case, $reason, $user));

            return $case->refresh();
        });
    }
}
