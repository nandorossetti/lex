<?php

namespace Tests\Feature\Courts;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Court;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CRUD del catálogo `courts` (Fase 3).
 *
 * Política aproximada (CourtPolicy):
 *  - admin, dirección, administrativo: CRUD completo.
 *  - abogado: lectura para combobox; sin mutación.
 *  - contabilidad: limitado.
 *  - colaborador externo y solo_lectura: sin mutación.
 *
 * Restricción BD: `proceedings.court_id` es restrictOnDelete (Migración F).
 * No se puede borrar un juzgado con procedimientos vivos.
 */
class CourtCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Juzgado de Primera Instancia nº 1 de Sevilla',
            'type' => 'juzgado_instancia',
            'jurisdiction' => 'civil',
            'city' => 'Sevilla',
            'judicial_district' => 'Sevilla',
            'address' => 'Av. del Greco, s/n',
            'phone' => '+34 955 005 000',
            'email' => 'juzgado1.sevilla@example.test',
        ], $overrides);
    }

    public function test_admin_can_store_court(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)
            ->post(route('courts.store'), $this->validPayload());

        $response->assertRedirect();
        $this->assertDatabaseHas('courts', [
            'name' => 'Juzgado de Primera Instancia nº 1 de Sevilla',
            'jurisdiction' => 'civil',
            'city' => 'Sevilla',
        ]);
    }

    public function test_storing_court_without_name_returns_validation_error(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)
            ->from(route('courts.index'))
            ->post(route('courts.store'), $this->validPayload(['name' => '']));

        $response->assertSessionHasErrors('name');
        self::assertSame(0, Court::query()->count());
    }

    public function test_admin_can_update_existing_court(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $court = Court::factory()->create([
            'name' => 'Nombre original',
            'city' => 'Sevilla',
        ]);

        $response = $this->actingAs($admin)
            ->put(route('courts.update', $court), $this->validPayload([
                'name' => 'Nombre actualizado',
                'city' => 'Sevilla',
            ]));

        $response->assertRedirect();
        $court->refresh();
        self::assertSame('Nombre actualizado', $court->name);
    }

    public function test_administrativo_can_store_court(): void
    {
        $user = $this->userWithRole(UserRole::Administrativo->value);

        $response = $this->actingAs($user)
            ->post(route('courts.store'), $this->validPayload([
                'name' => 'Juzgado de lo Social nº 3 de Sevilla',
                'type' => 'juzgado_social',
                'jurisdiction' => 'social',
            ]));

        $response->assertRedirect();
        $this->assertDatabaseCount('courts', 1);
    }

    public function test_abogado_can_read_courts_index_but_not_store(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        // Lectura permitida (combobox).
        $this->actingAs($abogado)
            ->get(route('courts.index'))
            ->assertOk();

        // Mutación denegada.
        $response = $this->actingAs($abogado)
            ->post(route('courts.store'), $this->validPayload());

        $response->assertForbidden();
    }

    public function test_colaborador_externo_cannot_store_or_update_courts(): void
    {
        $colab = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $court = Court::factory()->create();

        $this->actingAs($colab)
            ->post(route('courts.store'), $this->validPayload())
            ->assertForbidden();

        $this->actingAs($colab)
            ->put(route('courts.update', $court), $this->validPayload())
            ->assertForbidden();
    }

    public function test_solo_lectura_cannot_store_or_update_courts(): void
    {
        $sl = $this->userWithRole(UserRole::SoloLectura->value);
        $court = Court::factory()->create();

        $this->actingAs($sl)
            ->post(route('courts.store'), $this->validPayload())
            ->assertForbidden();

        $this->actingAs($sl)
            ->put(route('courts.update', $court), $this->validPayload())
            ->assertForbidden();
    }

    public function test_deleting_court_with_associated_proceedings_fails(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $court = Court::factory()->create();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        Proceeding::create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'jurisdiction' => 'civil',
            'procedure_type' => 'Procedimiento ordinario',
        ]);

        // BD restrictOnDelete debe rechazar el delete.
        $this->expectException(QueryException::class);
        $court->delete();
    }
}
