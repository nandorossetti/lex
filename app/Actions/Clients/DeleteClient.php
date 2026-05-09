<?php

namespace App\Actions\Clients;

use App\Models\Client;

class DeleteClient
{
    public function __invoke(Client $client): void
    {
        $client->delete();
    }
}
