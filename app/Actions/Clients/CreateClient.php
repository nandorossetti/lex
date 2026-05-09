<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateClient
{
    /**
     * Crea un cliente y, opcionalmente, sus contactos asociados.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(array $payload, ?User $user = null): Client
    {
        $contactsPayload = $payload['contacts'] ?? [];
        unset($payload['contacts'], $payload['email']); // email es solo dato del formulario; se persiste en contactos

        $payload['created_by'] = $user?->getKey();
        $payload['updated_by'] = $user?->getKey();

        return DB::transaction(function () use ($payload, $contactsPayload): Client {
            $client = Client::query()->create($payload);

            if (is_array($contactsPayload)) {
                foreach ($contactsPayload as $contact) {
                    if (! is_array($contact)) {
                        continue;
                    }
                    $client->contacts()->create($contact);
                }
            }

            return $client->fresh(['contacts']) ?? $client;
        });
    }
}
