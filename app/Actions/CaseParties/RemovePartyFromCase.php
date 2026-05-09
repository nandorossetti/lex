<?php

namespace App\Actions\CaseParties;

use App\Models\CaseParty;
use App\Models\User;

class RemovePartyFromCase
{
    public function __invoke(CaseParty $party, ?User $user = null): void
    {
        $party->delete();
    }
}
