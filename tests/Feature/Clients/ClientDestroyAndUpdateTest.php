<?php

namespace Tests\Feature\Clients;

use App\Enums\AuditAction;
use App\Enums\ClientType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClientDestroyAndUpdateTest extends TestCase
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
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_delete_endpoint_records_client_deleted_audit_and_soft_deletes(): void
    {
        $this->actingAsAdmin();

        $client = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'A borrar',
            'surname' => 'Tester',
            'document_type' => 'dni',
            'document_number' => '11111111H',
        ]);

        AuditLog::query()->delete();

        $this->delete(route('clients.destroy', $client))
            ->assertRedirect();

        // Soft delete (la fila sigue, deleted_at != null).
        self::assertSoftDeleted('clients', ['id' => $client->id]);

        $log = AuditLog::query()
            ->where('action', AuditAction::ClientDeleted->value)
            ->where('entity_type', Client::class)
            ->where('entity_id', $client->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'client.deleted audit must be recorded by HTTP DELETE flow');
    }

    public function test_update_with_document_number_already_used_by_another_client_returns_validation_error(): void
    {
        $this->actingAsAdmin();

        $existing = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Original',
            'surname' => 'Doc',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $other = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Otro',
            'surname' => 'Cliente',
            'document_type' => 'dni',
            'document_number' => '87654321X',
        ]);

        $this->put(route('clients.update', $other), [
            'type' => 'persona_fisica',
            'name' => 'Otro',
            'surname' => 'Cliente',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ])->assertSessionHasErrors('document_number');

        $other->refresh();
        self::assertSame('87654321X', $other->document_number, 'No debe sobreescribirse el documento');
        unset($existing);
    }

    public function test_update_keeping_same_document_number_for_self_passes(): void
    {
        $this->actingAsAdmin();

        $client = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Original',
            'surname' => 'Doc',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $this->put(route('clients.update', $client), [
            'type' => 'persona_fisica',
            'name' => 'Cambiado',
            'surname' => 'Doc',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ])->assertSessionDoesntHaveErrors();

        $client->refresh();
        self::assertSame('Cambiado', $client->name);
    }

    public function test_duplicate_check_excludes_soft_deleted_clients(): void
    {
        $this->actingAsAdmin();

        $client = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Eliminada',
            'surname' => 'Cliente',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);
        $client->delete(); // soft

        $response = $this->postJson(route('clients.duplicate-check'), [
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertOk();
        $response->assertJsonPath('exact', null);
        self::assertEmpty($response->json('similar') ?? []);
    }
}
