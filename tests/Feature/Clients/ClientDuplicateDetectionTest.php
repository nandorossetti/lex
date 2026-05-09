<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Endpoint de detección de duplicados antes de crear un cliente.
 *
 * Controlador esperado: App\Http\Controllers\Clients\DuplicateCheckController
 * Ruta: POST /clientes/comprobar-duplicado (JSON).
 *
 * Salida JSON esperada:
 *   {
 *     "exact":   null | { id, display_name, document_number },
 *     "similar": [ { id, display_name, score, reason }, ... ]
 *   }
 *
 * - "exact": match por (document_type, document_number) sobre clientes activos.
 * - "similar": coincidencias por email, teléfono o similitud trigram (pg_trgm)
 *   sobre nombre + apellido o razón social. El listado debe estar acotado
 *   (top N) y no exponer notas/datos sensibles.
 */
class ClientDuplicateDetectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create();
        $user->assignRole(UserRole::Administrativo->value);
        $this->actingAs($user);
    }

    public function test_returns_exact_match_when_document_number_already_exists(): void
    {
        $existing = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García López',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response = $this->postJson('/clientes/comprobar-duplicado', [
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertOk();
        $response->assertJsonPath('exact.id', $existing->id);
        $response->assertJsonStructure([
            'exact' => ['id', 'display_name'],
            'similar',
        ]);
    }

    public function test_returns_similar_match_when_email_belongs_to_existing_contact(): void
    {
        $existing = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Juan',
            'surname' => 'Pérez',
        ]);
        ClientContact::query()->create([
            'client_id' => $existing->id,
            'name' => 'Juan Pérez',
            'email' => 'juan@example.test',
            'is_primary' => true,
        ]);

        $response = $this->postJson('/clientes/comprobar-duplicado', [
            'email' => 'juan@example.test',
        ]);

        $response->assertOk();
        $response->assertJsonPath('exact', null);

        $similar = $response->json('similar');
        self::assertIsArray($similar);
        self::assertNotEmpty($similar, 'Email coincidente debería aparecer en similar');

        $ids = array_column($similar, 'id');
        self::assertContains($existing->id, $ids, 'El cliente con email coincidente debe estar en similar');
    }

    public function test_returns_similar_match_when_phone_belongs_to_existing_contact(): void
    {
        $existing = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Lucía',
            'surname' => 'Ramírez',
        ]);
        ClientContact::query()->create([
            'client_id' => $existing->id,
            'name' => 'Lucía Ramírez',
            'phone' => '+34666112233',
            'is_primary' => true,
        ]);

        $response = $this->postJson('/clientes/comprobar-duplicado', [
            'phone' => '+34666112233',
        ]);

        $response->assertOk();

        $ids = array_column($response->json('similar') ?? [], 'id');
        self::assertContains($existing->id, $ids, 'Teléfono coincidente debe aparecer en similar');
    }

    public function test_returns_similar_match_when_name_is_close_via_trigram_similarity(): void
    {
        // pg_trgm habilitado en migración enable_postgres_extensions.
        // Threshold por defecto en la implementación esperada: > 0.4.
        $existing = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'María',
            'surname' => 'Fernández de Córdoba',
        ]);

        $response = $this->postJson('/clientes/comprobar-duplicado', [
            'name' => 'Maria',
            'surname' => 'Fernandez de Cordoba',
        ]);

        $response->assertOk();

        $similar = $response->json('similar') ?? [];
        $ids = array_column($similar, 'id');
        self::assertContains(
            $existing->id,
            $ids,
            'Variantes con/sin tilde deberían producir similitud trigram suficiente'
        );

        // Cada elemento similar debe traer un score numérico para mostrar al usuario.
        $match = collect($similar)->firstWhere('id', $existing->id);
        self::assertArrayHasKey('score', $match ?? []);
    }

    public function test_returns_no_results_when_payload_is_empty(): void
    {
        $response = $this->postJson('/clientes/comprobar-duplicado', []);

        $response->assertOk();
        $response->assertExactJson([
            'exact' => null,
            'similar' => [],
        ]);
    }
}
