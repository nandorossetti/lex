<?php

namespace App\Actions\Communications;

use App\Models\Communication;
use Illuminate\Support\Facades\DB;

/**
 * Actualiza una Communication y resincroniza adjuntos si vienen en el payload.
 *
 * La auditoría `communication.updated` la dispara el trait Auditable al
 * detectar cambios; los campos sensibles (summary/next_action) se redactan
 * automáticamente por la whitelist del modelo.
 */
class UpdateCommunication
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Communication $com, array $data): Communication
    {
        return DB::transaction(function () use ($com, $data): Communication {
            $attributes = array_intersect_key(
                $data,
                array_flip([
                    'contact_id',
                    'type',
                    'direction',
                    'occurred_at',
                    'subject',
                    'summary',
                    'next_action',
                    'visibility',
                ]),
            );

            if ($attributes !== []) {
                $com->fill($attributes);
                $com->save();
            }

            if (array_key_exists('attachments', $data)) {
                $ids = array_map('intval', (array) $data['attachments']);
                $com->attachments()->sync($ids);
            }

            return $com->fresh(['attachments', 'user', 'contact']) ?? $com;
        });
    }
}
