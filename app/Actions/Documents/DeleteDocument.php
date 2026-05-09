<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Models\Document;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Soft delete del documento (los binarios se purgan en operación
 * Fase 10, no aquí: queremos poder restaurar el doc desde papelera).
 */
class DeleteDocument
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Document $document, User $user): void
    {
        DB::transaction(function () use ($document, $user): void {
            $document->delete();

            $this->audit->record(
                AuditAction::DocumentDeleted,
                $document,
                [],
                [],
                [
                    'case_id' => $document->case_id,
                ],
                $user->getKey(),
            );
        });
    }
}
