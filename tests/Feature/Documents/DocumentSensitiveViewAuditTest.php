<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Trazabilidad de visualización para documentos sensibles (CLAUDE.md sec. 11).
 *
 * - Si el caso (o el documento) tiene confidencialidad ≥ muy_confidencial,
 *   el preview/show registra `document.viewed` con metadata
 *   `confidentiality_level`.
 * - Para confidencialidad normal NO se registra (evitamos ruido y exposición
 *   innecesaria de PII en audit_logs).
 */
class DocumentSensitiveViewAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
        Bus::fake();
    }

    private function caseWithDocument(string $confidentiality): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
            'confidentiality_level' => $confidentiality,
        ]);

        $this->post(route('documents.store', $case), [
            'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
            'title' => 'Demanda',
            'document_type' => 'demanda',
        ])->assertRedirect();

        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        return [$admin, $document];
    }

    public function test_preview_of_muy_confidencial_doc_records_viewed_audit(): void
    {
        [, $document] = $this->caseWithDocument(ConfidentialityLevel::MuyConfidencial->value);

        AuditLog::query()->where('action', AuditAction::DocumentViewed->value)->delete();

        $this->get(route('documents.show', $document))->assertOk();

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.viewed audit no registrado para doc sensible');
        self::assertSame(
            ConfidentialityLevel::MuyConfidencial->value,
            $log->metadata['confidentiality_level'] ?? null,
            'metadata.confidentiality_level debe registrarse'
        );
    }

    public function test_preview_of_normal_doc_does_not_record_viewed_audit(): void
    {
        [, $document] = $this->caseWithDocument(ConfidentialityLevel::Normal->value);

        AuditLog::query()->where('action', AuditAction::DocumentViewed->value)->delete();

        $this->get(route('documents.show', $document))->assertOk();

        $count = AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $document->id)
            ->count();

        self::assertSame(
            0,
            $count,
            'Visualización de doc normal NO debe disparar document.viewed'
        );
    }
}
