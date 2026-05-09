<?php

namespace App\Actions\CaseParties;

use App\Models\CaseParty;
use App\Models\User;

class UpdateCaseParty
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(CaseParty $party, array $payload, ?User $user = null): CaseParty
    {
        unset($payload['case_id']); // case_id es inmutable
        $party->fill($payload);
        if ($party->isDirty()) {
            $party->save();
        }

        return $party->refresh();
    }
}
