<?php

namespace App\Actions\Communications;

use App\Models\Communication;

/**
 * Soft-delete de una Communication. La auditoría `communication.deleted`
 * la dispara el trait Auditable.
 */
class DeleteCommunication
{
    public function __invoke(Communication $com): void
    {
        $com->delete();
    }
}
