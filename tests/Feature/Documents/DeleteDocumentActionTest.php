<?php

namespace Tests\Feature\Documents;

use App\Actions\Documents\DeleteDocument;
use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura directa de App\Actions\Documents\DeleteDocument: soft-delete +
 * auditoría `document.deleted` con metadata case_id, y la ruta del controlador
 * DestroyController (éxito con caso, sin caso, y autorización denegada).
 */
class DeleteDocumentActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_action_soft_deletes_document_and_records_audit(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create();
        $document = Document::factory()->create(['case_id' => $case->id]);

        app(DeleteDocument::class)($document, $user);

        $this->assertSoftDeleted('documents', ['id' => $document->id]);

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentDeleted->value)
            ->where('entity_id', (string) $document->id)
            ->latest('id')
            ->first();

        self::assertNotNull($log, 'document.deleted audit no registrado');
        self::assertSame($user->id, (int) $log->user_id);
        self::assertSame($case->id, $log->metadata['case_id'] ?? null);
    }

    public function test_action_records_null_case_id_metadata_for_orphan_document(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $document = Document::factory()->create(['case_id' => null]);

        app(DeleteDocument::class)($document, $user);

        $this->assertSoftDeleted('documents', ['id' => $document->id]);

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentDeleted->value)
            ->where('entity_id', (string) $document->id)
            ->latest('id')
            ->first();

        self::assertNotNull($log);
        // case_id null: el logger puede omitir la clave o guardarla como null;
        // en ningún caso debe apuntar a un id real.
        $metadata = is_array($log->metadata) ? $log->metadata : [];
        self::assertNull($metadata['case_id'] ?? null);
    }

    public function test_destroy_controller_redirects_to_case_when_authorized(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Direccion->value);

        $case = LegalCase::factory()->create(['responsible_user_id' => $user->id]);
        $document = Document::factory()->create(['case_id' => $case->id]);

        $this->actingAs($user)
            ->delete(route('documents.destroy', $document))
            ->assertRedirect(route('cases.show', $case->id))
            ->assertSessionHas('status', 'Documento eliminado.');

        $this->assertSoftDeleted('documents', ['id' => $document->id]);
    }

    public function test_destroy_controller_redirects_to_dashboard_when_no_case(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $document = Document::factory()->create(['case_id' => null]);

        $this->actingAs($user)
            ->delete(route('documents.destroy', $document))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Documento eliminado.');
    }

    public function test_destroy_controller_forbidden_for_abogado_role(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create(['responsible_user_id' => $user->id]);
        $document = Document::factory()->create(['case_id' => $case->id]);

        $this->actingAs($user)
            ->delete(route('documents.destroy', $document))
            ->assertForbidden();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'deleted_at' => null,
        ]);
    }
}
