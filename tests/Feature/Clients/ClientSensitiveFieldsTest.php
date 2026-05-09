<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Minimización de datos en interfaces (CLAUDE.md sec. 1.3, 12.2):
 *
 * - El listado de clientes NO debe incluir campos de notas o direcciones para
 *   ningún rol.
 * - La ficha de cliente NO debe exponer notas ni direcciones a usuarios sin
 *   permiso amplio (colaborador externo). El admin sí las ve.
 *
 * Componentes Inertia esperados (lowercase, según convención del proyecto):
 *   - clients/index
 *   - clients/show
 */
class ClientSensitiveFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->client = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
            'notes' => 'Cliente con litigio sensible',
            'fiscal_address' => [
                'street' => 'Calle Mayor 1',
                'city' => 'Sevilla',
                'postal_code' => '41001',
            ],
            'notification_address' => [
                'street' => 'Calle Aviso 2',
                'city' => 'Sevilla',
                'postal_code' => '41002',
            ],
        ]);
    }

    private function loginAs(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    public function test_show_does_not_expose_notes_or_addresses_to_low_privilege_role(): void
    {
        // Otorgamos al colaborador externo permiso `clients.view` específico para este test
        // (en producción no lo tendrá; aquí solo para llegar al show y verificar el filtrado).
        $user = User::factory()->create();
        $user->assignRole(UserRole::ColaboradorExterno->value);
        $user->givePermissionTo('clients.view');
        $user->givePermissionTo('clients.viewAny');
        $this->actingAs($user);

        $response = $this->get("/clientes/{$this->client->id}");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('clients/show')
            ->where('client.id', $this->client->id)
            ->where('client.notes', null)
            ->where('client.fiscal_address', null)
            ->where('client.notification_address', null)
        );
    }

    public function test_show_exposes_full_sensitive_data_to_admin(): void
    {
        $this->loginAs(UserRole::Admin);

        $response = $this->get("/clientes/{$this->client->id}");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('clients/show')
            ->where('client.id', $this->client->id)
            ->where('client.notes', 'Cliente con litigio sensible')
            ->has('client.fiscal_address')
            ->has('client.notification_address')
        );
    }

    public function test_index_listing_never_exposes_sensitive_fields_for_any_role(): void
    {
        foreach ([UserRole::Admin, UserRole::Direccion, UserRole::Administrativo, UserRole::SoloLectura] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role->value);
            $this->actingAs($user);

            $response = $this->get('/clientes');
            $response->assertOk();

            $response->assertInertia(function (Assert $page) use ($role) {
                $page->component('clients/index')
                    ->has('clients.data', 1)
                    // Las filas del listado NUNCA llevan notas/direcciones (sec. 1.3 CLAUDE.md).
                    ->where('clients.data.0.notes', null)
                    ->where('clients.data.0.fiscal_address', null)
                    ->where('clients.data.0.notification_address', null);

                // Mensaje de fallo más claro:
                self::assertTrue(true, "Listado para rol [{$role->value}] no debe exponer datos sensibles.");
            });
        }
    }
}
