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
 * Cobertura de creación de clientes vía POST /clientes.
 *
 * - Form Request esperado: App\Http\Requests\Clients\StoreClientRequest.
 * - Reglas condicionales por tipo (persona_fisica → name+surname obligatorios;
 *   persona_juridica → business_name obligatorio).
 * - Validación de documento delegada a App\Rules\ValidSpanishDocument.
 */
class ClientCreationTest extends TestCase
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

    public function test_admin_can_create_persona_fisica_client_with_valid_dni(): void
    {
        $this->actingAsAdmin();

        $response = $this->post('/clientes', [
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García López',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertRedirect(route('clients.index'));

        self::assertDatabaseHas('clients', [
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García López',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);
    }

    public function test_admin_can_create_persona_juridica_client_with_valid_cif(): void
    {
        $this->actingAsAdmin();

        $response = $this->post('/clientes', [
            'type' => 'persona_juridica',
            'business_name' => 'Bufete Ejemplo SL',
            'document_type' => 'cif',
            'document_number' => 'B12345674',
        ]);

        $response->assertRedirect(route('clients.index'));

        self::assertDatabaseHas('clients', [
            'type' => 'persona_juridica',
            'business_name' => 'Bufete Ejemplo SL',
            'document_number' => 'B12345674',
        ]);

        // Persona jurídica no requiere nombre/apellido individual.
        $client = Client::query()->where('document_number', 'B12345674')->first();
        self::assertNotNull($client);
        self::assertNull($client->name);
        self::assertNull($client->surname);
    }

    public function test_persona_fisica_without_name_returns_validation_error(): void
    {
        $this->actingAsAdmin();

        $response = $this->from('/clientes/crear')->post('/clientes', [
            'type' => 'persona_fisica',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertRedirect('/clientes/crear');
        $response->assertSessionHasErrors('name');

        self::assertDatabaseMissing('clients', ['surname' => 'García']);
    }

    public function test_persona_juridica_without_business_name_returns_validation_error(): void
    {
        $this->actingAsAdmin();

        $response = $this->from('/clientes/crear')->post('/clientes', [
            'type' => 'persona_juridica',
            'document_type' => 'cif',
            'document_number' => 'B12345674',
        ]);

        $response->assertRedirect('/clientes/crear');
        $response->assertSessionHasErrors('business_name');

        self::assertDatabaseMissing('clients', ['document_number' => 'B12345674']);
    }

    public function test_admin_can_create_otro_type_client_with_minimal_notes(): void
    {
        $this->actingAsAdmin();

        $response = $this->post('/clientes', [
            'type' => 'otro',
            'business_name' => 'Comunidad Vecinal C/ Ejemplo 1',
            'notes' => 'Comunidad de propietarios sin CIF asignado todavía.',
        ]);

        $response->assertRedirect(route('clients.index'));

        self::assertDatabaseHas('clients', [
            'type' => 'otro',
            'business_name' => 'Comunidad Vecinal C/ Ejemplo 1',
        ]);
    }
}
