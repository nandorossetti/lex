<?php

namespace App\Actions\Proceedings;

use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;

class UpsertProceeding
{
    /**
     * Crea o actualiza un procedimiento dentro de un expediente.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, ?Proceeding $existing = null, ?User $user = null): Proceeding
    {
        if ($existing !== null) {
            unset($payload['case_id']);
            $existing->fill($payload);
            if ($existing->isDirty()) {
                $existing->save();
            }

            return $existing->refresh();
        }

        $payload['case_id'] = $case->id;

        return Proceeding::query()->create($payload);
    }
}
