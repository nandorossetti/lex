<?php

namespace Tests\Feature\Clients;

use App\Enums\ClientType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClientShowMinimisationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function client(): Client
    {
        return Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Marta',
            'surname' => 'García',
            'birth_date' => '1985-04-12',
            'nationality' => 'ES',
            'marital_status' => 'casada',
            'profession' => 'arquitecta',
            'notes' => 'Información sensible interna',
            'fiscal_address' => ['calle' => 'Falsa 123', 'cp' => '28001', 'municipio' => 'Madrid', 'provincia' => 'Madrid', 'pais' => 'ES'],
            'notification_address' => ['calle' => 'Otra 5', 'cp' => '28002', 'municipio' => 'Madrid', 'provincia' => 'Madrid', 'pais' => 'ES'],
        ]);
    }

    public function test_admin_sees_all_personal_fields(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $client = $this->client();

        $this->actingAs($admin)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/show')
                ->where('client.notes', 'Información sensible interna')
                ->where('client.birth_date', '1985-04-12')
                ->where('client.nationality', 'ES')
                ->where('client.marital_status', 'casada')
                ->where('client.profession', 'arquitecta')
            );
    }

    public function test_solo_lectura_role_does_not_see_sensitive_personal_fields(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::SoloLectura->value);
        $client = $this->client();

        $this->actingAs($user)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/show')
                ->where('client.notes', null)
                ->where('client.fiscal_address', null)
                ->where('client.notification_address', null)
                ->where('client.birth_date', null)
                ->where('client.nationality', null)
                ->where('client.marital_status', null)
                ->where('client.profession', null)
            );
    }

    public function test_contabilidad_role_does_not_see_sensitive_personal_fields(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Contabilidad->value);
        $client = $this->client();

        $this->actingAs($user)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.notes', null)
                ->where('client.birth_date', null)
                ->where('client.nationality', null)
                ->where('client.marital_status', null)
                ->where('client.profession', null)
            );
    }

    public function test_abogado_with_update_permission_can_see_sensitive_personal_fields(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);
        $client = $this->client();

        $this->actingAs($user)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.notes', 'Información sensible interna')
                ->where('client.birth_date', '1985-04-12')
                ->where('client.profession', 'arquitecta')
            );
    }
}
