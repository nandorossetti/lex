<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\User;

class UpdateClient
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(Client $client, array $payload, ?User $user = null): Client
    {
        unset($payload['contacts'], $payload['email']);

        $payload['updated_by'] = $user?->getKey();

        $client->fill($payload);
        $client->save();

        return $client->fresh() ?? $client;
    }
}
