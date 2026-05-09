<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\OcrStatus;
use App\Enums\UserRole;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Security\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Fixes de cierre Fase 4: bloqueantes code-review (B-1 filesystems split,
 * B-2 OcrStatus cast, B-3 OCR reset al subir nueva versión) + filtro Art. 9
 * y sanitización error_message del audit security.
 */
class Fase4SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
    }

    public function test_local_disk_root_is_separated_from_local_private_to_prevent_serve_leak(): void
    {
        $localRoot = config('filesystems.disks.local.root');
        $privateRoot = config('filesystems.disks.local_private.root');

        self::assertNotSame(
            $privateRoot,
            $localRoot,
            'B-1: `local` y `local_private` deben tener roots distintos para evitar leaks vía serve=true.',
        );
        self::assertFalse(
            (bool) config('filesystems.disks.local.serve'),
            'B-1: `local.serve` debe ser false; los binarios privados solo se sirven via DownloadController.',
        );
    }

    public function test_document_ocr_status_is_cast_to_enum_not_string(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => User::factory()->create()->id,
            'ocr_status' => OcrStatus::Done->value,
        ]);

        self::assertInstanceOf(OcrStatus::class, $document->fresh()->ocr_status,
            'B-2: ocr_status debe castearse a OcrStatus enum.');
    }

    public function test_uploading_new_version_resets_ocr_status_to_pending(): void
    {
        Bus::fake();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->post(route('documents.store', $case), [
            'title' => 'Demanda',
            'document_type' => 'demanda',
            'file' => UploadedFile::fake()->create('demanda.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        /** @var Document $document */
        $document = Document::query()->latest('id')->first();

        // Simulamos que el OCR de v1 ya completó (estado intermedio frecuente
        // en producción cuando el usuario sube v2 antes de que el job termine).
        $document->update([
            'ocr_status' => OcrStatus::Done->value,
            'ocr_text' => 'texto v1',
        ]);

        $this->post(route('document-versions.store', $document), [
            'change_note' => 'corrección',
            'file' => UploadedFile::fake()->create('demanda.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $document->refresh();

        self::assertSame(OcrStatus::Pending, $document->ocr_status,
            'B-3: tras subir v2, ocr_status debe quedar `pending` (no `done` huérfano).');
        self::assertNull($document->ocr_text,
            'B-3: tras subir v2, ocr_text se invalida (corresponde a v1).');
    }

    public function test_analyzer_skips_especialmente_protegido_documents_with_audit_reason(): void
    {
        config([
            'lex.documents.analyzer' => 'claude',
            'services.anthropic.api_key' => 'sk-ant-test',
            'lex.documents.analyzer_skip_levels' => [ConfidentialityLevel::EspecialmenteProtegido->value],
        ]);

        $admin = User::factory()->create();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'ocr_status' => OcrStatus::Pending->value,
        ]);
        $version = DocumentVersion::factory()->create([
            'document_id' => $document->id,
            'version' => $document->current_version,
            'uploaded_by' => $admin->id,
        ]);

        Http::preventStrayRequests();

        AuditLog::query()->delete();
        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        $document->refresh();
        self::assertSame(OcrStatus::Skipped, $document->ocr_status,
            'Security #1: doc cuya confidencialidad efectiva es Art. 9 NO debe ir a Claude.');

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrCompleted->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'Debe registrarse audit con motivo art9_protected.');
        self::assertSame('art9_protected', $log->metadata['reason'] ?? null);
    }
}
