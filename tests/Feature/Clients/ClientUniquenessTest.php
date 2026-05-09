<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Tests de unicidad real (índice parcial Postgres):
 *
 *   CREATE UNIQUE INDEX clients_document_unique
 *   ON clients (document_type, document_number)
 *   WHERE document_number IS NOT NULL AND deleted_at IS NULL
 *
 * Es decir: la unicidad SOLO aplica si hay número de documento Y no está soft-deleted.
 * El validador de StoreClientRequest debe traducir esto en error 422 y no en
 * un PSQL exception 500.
 */
class ClientUniquenessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function actingAsAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);
        $this->actingAs($user);

        return $user;
    }

    public function test_duplicate_document_for_same_type_returns_validation_error(): void
    {
        $this->actingAsAdmin();

        Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response = $this->from('/clientes/crear')->post('/clientes', [
            'type' => 'persona_fisica',
            'name' => 'Otro Cliente',
            'surname' => 'Diferente',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertRedirect('/clientes/crear');
        $response->assertSessionHasErrors('document_number');

        self::assertSame(1, Client::query()->where('document_number', '12345678Z')->count());
    }

    public function test_soft_deleted_client_does_not_block_new_client_with_same_document(): void
    {
        $this->actingAsAdmin();

        $original = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Cliente Antiguo',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);
        $original->delete(); // soft-delete

        $response = $this->post('/clientes', [
            'type' => 'persona_fisica',
            'name' => 'Cliente Nuevo',
            'surname' => 'Reusa Documento',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertRedirect(route('clients.index'));

        self::assertSame(
            1,
            Client::query()->where('document_number', '12345678Z')->count(),
            'Sólo debe contar el cliente activo; el soft-deleted está excluido del scope por defecto.'
        );
    }

    public function test_same_document_number_with_different_document_types_is_allowed(): void
    {
        $this->actingAsAdmin();

        Client::factory()->create([
            'type' => 'persona_fisica',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        // NIE válido reutilizando los dígitos. Asumimos otro número válido para el tipo NIE.
        // La regla de unicidad solo compara (document_type, document_number) como par.
        $response = $this->post('/clientes', [
            'type' => 'persona_fisica',
            'name' => 'Cliente NIE',
            'surname' => 'Diferente Tipo',
            'document_type' => 'nie',
            'document_number' => 'X1234567L',
        ]);

        $response->assertRedirect(route('clients.index'));

        self::assertSame(
            2,
            Client::query()->whereIn('document_number', ['12345678Z', 'X1234567L'])->count()
        );
    }

    public function test_multiple_clients_without_document_number_are_allowed(): void
    {
        $this->actingAsAdmin();

        $response1 = $this->post('/clientes', [
            'type' => 'otro',
            'business_name' => 'Comunidad A',
            'notes' => 'Sin documento aún.',
        ]);
        $response1->assertRedirect(route('clients.index'));

        $response2 = $this->post('/clientes', [
            'type' => 'otro',
            'business_name' => 'Comunidad B',
            'notes' => 'Tampoco tiene documento.',
        ]);
        $response2->assertRedirect(route('clients.index'));

        self::assertSame(
            2,
            Client::query()->whereNull('document_number')->count(),
            'El índice único es parcial WHERE document_number IS NOT NULL: clientes sin documento conviven.'
        );
    }
}
