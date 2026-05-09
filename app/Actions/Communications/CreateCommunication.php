<?php

namespace App\Actions\Communications;

use App\Enums\CommunicationVisibility;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crea una Communication y sincroniza adjuntos en una transacción.
 *
 * La auditoría `communication.created` la dispara el trait Auditable al
 * persistir el modelo (via AuditLogger). No se duplica aquí.
 */
class CreateCommunication
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(LegalCase $case, array $data, User $user): Communication
    {
        return DB::transaction(function () use ($case, $data, $user): Communication {
            /** @var Communication $com */
            $com = Communication::query()->create([
                'case_id' => $case->id,
                'user_id' => $user->getKey(),
                'contact_id' => $data['contact_id'] ?? null,
                'type' => (string) $data['type'],
                'direction' => (string) $data['direction'],
                'occurred_at' => $data['occurred_at'],
                'subject' => $data['subject'] ?? null,
                'summary' => $data['summary'] ?? null,
                'next_action' => $data['next_action'] ?? null,
                'visibility' => $data['visibility'] ?? CommunicationVisibility::Interna->value,
            ]);

            $attachments = (array) ($data['attachments'] ?? []);
            if ($attachments !== []) {
                $com->attachments()->sync(array_map('intval', $attachments));
            }

            return $com->fresh(['attachments', 'user', 'contact']) ?? $com;
        });
    }
}
