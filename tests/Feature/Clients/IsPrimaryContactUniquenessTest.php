<?php

namespace Tests\Feature\Clients;

use App\Models\Client;
use App\Models\ClientContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La migración aplica un índice único parcial:
 *
 *   CREATE UNIQUE INDEX client_contacts_one_primary
 *   ON client_contacts (client_id) WHERE is_primary = TRUE
 *
 * El índice por sí solo lanzaría una excepción Postgres si dos contactos del
 * mismo cliente intentan ser primarios. Para una experiencia funcional
 * razonable, esperamos que el observer del modelo ClientContact desmarque
 * cualquier "primario" anterior cuando se promueve uno nuevo.
 *
 * Observer esperado: App\Observers\ClientContactObserver, registrado en el
 * AppServiceProvider o vía atributo. Garantiza atomicidad (transacción).
 */
class IsPrimaryContactUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_non_primary_contacts_can_coexist(): void
    {
        $client = Client::factory()->create();

        $a = ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto A',
            'is_primary' => false,
        ]);
        $b = ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto B',
            'is_primary' => false,
        ]);

        self::assertFalse((bool) $a->fresh()->is_primary);
        self::assertFalse((bool) $b->fresh()->is_primary);
        self::assertSame(2, $client->contacts()->count());
    }

    public function test_first_contact_marked_as_primary_remains_primary(): void
    {
        $client = Client::factory()->create();

        $a = ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto A',
            'is_primary' => true,
        ]);

        self::assertTrue((bool) $a->fresh()->is_primary);
    }

    public function test_promoting_second_contact_demotes_the_previous_primary(): void
    {
        $client = Client::factory()->create();

        $first = ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto Primero',
            'is_primary' => true,
        ]);

        $second = ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto Segundo',
            'is_primary' => false,
        ]);

        // Acción: promover el segundo a primario.
        $second->update(['is_primary' => true]);

        // El observer debe haber desmarcado al primero.
        self::assertFalse(
            (bool) $first->fresh()->is_primary,
            'El contacto anterior debe quedar desmarcado al promover otro a primario'
        );
        self::assertTrue((bool) $second->fresh()->is_primary);

        self::assertSame(
            1,
            ClientContact::query()
                ->where('client_id', $client->id)
                ->where('is_primary', true)
                ->count(),
            'Sólo debe existir un contacto primario por cliente'
        );
    }

    public function test_primary_contacts_are_independent_per_client(): void
    {
        $clientA = Client::factory()->create();
        $clientB = Client::factory()->create();

        $primaryA = ClientContact::query()->create([
            'client_id' => $clientA->id,
            'name' => 'Primario A',
            'is_primary' => true,
        ]);
        $primaryB = ClientContact::query()->create([
            'client_id' => $clientB->id,
            'name' => 'Primario B',
            'is_primary' => true,
        ]);

        self::assertTrue((bool) $primaryA->fresh()->is_primary);
        self::assertTrue((bool) $primaryB->fresh()->is_primary,
            'El índice único es por client_id; otro cliente no debe verse afectado');
    }
}
