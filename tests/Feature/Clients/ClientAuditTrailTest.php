<?php

namespace Tests\Feature\Clients;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verifica que el modelo Client usa el trait Auditable con la configuración:
 *
 *   protected array $auditable = [
 *       'action_prefix' => 'client',
 *       'sensitive' => ['notes', 'fiscal_address', 'notification_address'],
 *   ];
 *
 * y que las acciones HTTP (POST/PUT/DELETE) producen los logs esperados.
 */
class ClientAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);
    }

    public function test_creating_client_records_client_created_audit_with_redacted_sensitive_fields(): void
    {
        AuditLog::query()->delete();

        $response = $this->post('/clientes', [
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
            'notes' => 'Datos confidenciales internos',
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
        $response->assertRedirect();

        $client = Client::query()->where('document_number', '12345678Z')->firstOrFail();

        $log = AuditLog::query()
            ->where('action', AuditAction::ClientCreated->value)
            ->where('entity_type', Client::class)
            ->where('entity_id', $client->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'client.created audit log no registrado');
        self::assertNull($log->old_values);

        // RGPD/Art. 5.1.c: el log de creación se reduce a la whitelist operativa.
        // PII (name/surname/document_number/business_name) NO se duplica en el log.
        self::assertSame('persona_fisica', $log->new_values['type'] ?? null);
        self::assertSame('dni', $log->new_values['document_type'] ?? null);
        self::assertArrayNotHasKey('name', $log->new_values ?? []);
        self::assertArrayNotHasKey('surname', $log->new_values ?? []);
        self::assertArrayNotHasKey('document_number', $log->new_values ?? []);
        self::assertArrayNotHasKey('notes', $log->new_values ?? []);
        self::assertArrayNotHasKey('fiscal_address', $log->new_values ?? []);
        self::assertArrayNotHasKey('notification_address', $log->new_values ?? []);
    }

    public function test_updating_client_records_client_updated_with_diff_and_redacts_sensitive_fields(): void
    {
        $client = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Marta',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
            'notes' => 'Notas originales',
        ]);

        AuditLog::query()->delete();

        $response = $this->put("/clientes/{$client->id}", [
            'type' => 'persona_fisica',
            'name' => 'Marta María',
            'surname' => 'García',
            'document_type' => 'dni',
            'document_number' => '12345678Z',
            'notes' => 'Notas actualizadas internas',
        ]);
        $response->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::ClientUpdated->value)
            ->where('entity_id', $client->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'client.updated audit log no registrado');
        self::assertSame('Marta', $log->old_values['name'] ?? null);
        self::assertSame('Marta María', $log->new_values['name'] ?? null);

        // notes redactado en ambos lados.
        self::assertArrayNotHasKey('notes', $log->old_values ?? []);
        self::assertArrayNotHasKey('notes', $log->new_values ?? []);
    }

    public function test_deleting_client_records_client_deleted_with_redacted_old_values(): void
    {
        $client = Client::factory()->create([
            'type' => 'persona_fisica',
            'name' => 'Luis',
            'surname' => 'Romero',
            'document_type' => 'dni',
            'document_number' => '87654321X',
            'notes' => 'Datos sensibles que no deben aparecer en old_values',
        ]);
        $clientId = $client->id;

        AuditLog::query()->delete();

        $response = $this->delete("/clientes/{$clientId}");
        $response->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::ClientDeleted->value)
            ->where('entity_id', $clientId)
            ->latest('id')->first();

        self::assertNotNull($log, 'client.deleted audit log no registrado');
        self::assertSame('Luis', $log->old_values['name'] ?? null);
        self::assertSame('Romero', $log->old_values['surname'] ?? null);
        self::assertNull($log->new_values);

        self::assertArrayNotHasKey('notes', $log->old_values ?? []);
        self::assertArrayNotHasKey('fiscal_address', $log->old_values ?? []);
        self::assertArrayNotHasKey('notification_address', $log->old_values ?? []);
    }
}
