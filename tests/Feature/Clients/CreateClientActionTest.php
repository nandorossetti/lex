<?php

namespace Tests\Feature\Clients;

use App\Actions\Clients\CreateClient;
use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura directa de App\Actions\Clients\CreateClient: alta con/sin
 * contactos, stamping de created_by/updated_by, descarte del campo
 * auxiliar `email`, y robustez frente a contactos no-array.
 */
class CreateClientActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_client_with_user_stamps_and_drops_email_key(): void
    {
        $user = User::factory()->create();

        $client = app(CreateClient::class)([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Ana',
            'surname' => 'García López',
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => '99000001R',
            'email' => 'descartado@example.com',
        ], $user);

        self::assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'Ana',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        // `email` no es columna de clients: no debe persistirse ahí.
        self::assertArrayNotHasKey('email', $client->getAttributes());
    }

    public function test_creates_client_with_contacts(): void
    {
        $client = app(CreateClient::class)([
            'type' => ClientType::PersonaJuridica->value,
            'business_name' => 'Bufete Sintético ABC SL',
            'document_type' => ClientDocumentType::Cif->value,
            'document_number' => 'B12345674',
            'contacts' => [
                ['name' => 'Contacto Uno', 'email' => 'uno@example.com', 'is_primary' => true],
                'esto-no-es-array',
                ['name' => 'Contacto Dos', 'phone' => '+34 600 000 002'],
            ],
        ]);

        self::assertCount(2, $client->contacts, 'Solo los contactos array se crean');
        self::assertNull($client->created_by);
    }

    public function test_handles_non_array_contacts_payload(): void
    {
        $client = app(CreateClient::class)([
            'type' => ClientType::Autonomo->value,
            'name' => 'Luis',
            'surname' => 'Marín',
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => '99000002W',
            'contacts' => 'no-es-array',
        ]);

        self::assertCount(0, $client->contacts);
    }
}
