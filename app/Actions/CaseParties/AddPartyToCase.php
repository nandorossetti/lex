<?php

namespace App\Actions\CaseParties;

use App\Models\CaseParty;
use App\Models\LegalCase;
use App\Models\User;

class AddPartyToCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, ?User $user = null): CaseParty
    {
        $payload['case_id'] = $case->id;

        return CaseParty::query()->create($payload);
    }
}
