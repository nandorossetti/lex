<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\OcrStatus;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Documents\DocumentAnalysisResult;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Security\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * B6 — Whitelist sobre `metadata` que produce el analizador IA.
 *
 * Riesgo: la IA puede devolver claves no contempladas (`partes_full`,
 * `dnis`, `direcciones`...) con PII de terceros. Persistirlas amplía
 * superficie sin justificación operativa. Solo se aceptan las claves del
 * contrato: `fechas`, `importes`, `partes_count`, `suggested_type`.
 *
 * Además: cuando el documento es `muy_confidencial+` y la metadata IA se
 * actualiza, debe quedar audit `document.viewed_sensitive` con
 * `reason=ocr_metadata_update`.
 */
class AnalyzeDocumentMetadataWhitelistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');

        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', 'test-key');
        Config::set('lex.documents.analyzer_skip_levels', [
            ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);
    }

    private function analyzerReturning(array $metadata, ?string $suggestedType = 'demanda'): DocumentAnalysisServiceInterface
    {
        return new class($metadata, $suggestedType) implements DocumentAnalysisServiceInterface
        {
            public function __construct(
                private array $metadata,
                private ?string $suggestedType,
            ) {}

            public function analyze(DocumentVersion $version): DocumentAnalysisResult
            {
                return new DocumentAnalysisResult(
                    text: 'Texto extraído',
                    metadata: $this->metadata,
                    suggestedType: $this->suggestedType,
                    confidence: 0.9,
                );
            }

            public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
            {
                return $this->analyze(new DocumentVersion());
            }
        };
    }

    private function makeDocument(string $level): Document
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $path = 'cases/test/'.Str::uuid().'/v1.pdf';
        Storage::disk('local_private')->put($path, 'fake');

        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'confidentiality_level' => $level,
            'ocr_status' => OcrStatus::Pending->value,
            'current_version' => 1,
            'metadata' => null,
        ]);

        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => 1,
            'uploaded_by' => $admin->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => 4,
            'checksum' => hash('sha256', 'fake'),
            'change_note' => null,
        ]);

        return $document;
    }

    public function test_only_whitelisted_keys_persist_in_metadata(): void
    {
        $analyzer = $this->analyzerReturning([
            // Permitidas:
            'fechas' => ['2026-01-01', '2026-02-15'],
            'importes' => [1500.00, 250.50],
            'partes_count' => 3,
            'suggested_type' => 'demanda',
            // NO permitidas — PII de terceros / superficie innecesaria:
            'partes_full' => [
                ['name' => 'Juan Pérez', 'dni' => '12345678X'],
                ['name' => 'María Gómez', 'dni' => '99999999Z'],
            ],
            'dnis' => ['12345678X'],
            'direcciones' => ['C/ Falsa 123'],
            'notas_libres' => 'el demandado padece...',
        ], 'demanda');

        $this->app->instance(DocumentAnalysisServiceInterface::class, $analyzer);

        $document = $this->makeDocument(ConfidentialityLevel::Normal->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        $document->refresh();
        $persisted = is_array($document->metadata) ? $document->metadata : [];

        // Whitelist presente:
        self::assertArrayHasKey('fechas', $persisted);
        self::assertArrayHasKey('importes', $persisted);
        self::assertArrayHasKey('partes_count', $persisted);
        self::assertSame(3, $persisted['partes_count']);
        self::assertArrayHasKey('suggested_type', $persisted);

        // NO whitelist:
        self::assertArrayNotHasKey('partes_full', $persisted, 'partes_full filtra PII y NO debe persistirse');
        self::assertArrayNotHasKey('dnis', $persisted);
        self::assertArrayNotHasKey('direcciones', $persisted);
        self::assertArrayNotHasKey('notas_libres', $persisted);
    }

    public function test_audit_viewed_sensitive_when_muy_confidencial_metadata_update(): void
    {
        $analyzer = $this->analyzerReturning([
            'fechas' => ['2026-01-01'],
            'partes_count' => 1,
        ], 'escrito');

        $this->app->instance(DocumentAnalysisServiceInterface::class, $analyzer);

        $document = $this->makeDocument(ConfidentialityLevel::MuyConfidencial->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        AuditLog::query()->where('action', AuditAction::CaseViewedSensitive->value)->delete();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        // Buscamos cualquier `viewed_sensitive` enlazada al documento o caso
        // con razón `ocr_metadata_update`.
        $log = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', $document->id)
            ->latest('id')
            ->first();

        self::assertNotNull(
            $log,
            'Debe registrarse case_viewed_sensitive para muy_confidencial+ con motivo ocr_metadata_update'
        );

        $metadata = $log->metadata ?? [];
        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true) ?? [];
        }

        self::assertSame(
            'ocr_metadata_update',
            $metadata['reason'] ?? null,
            'metadata.reason debe ser ocr_metadata_update'
        );
    }

    public function test_normal_confidentiality_does_not_emit_viewed_sensitive(): void
    {
        $analyzer = $this->analyzerReturning([
            'fechas' => ['2026-01-01'],
        ], 'escrito');

        $this->app->instance(DocumentAnalysisServiceInterface::class, $analyzer);

        $document = $this->makeDocument(ConfidentialityLevel::Normal->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        AuditLog::query()->where('action', AuditAction::CaseViewedSensitive->value)->delete();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        $count = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', $document->id)
            ->count();

        self::assertSame(
            0,
            $count,
            'Para confidencialidad normal NO debe emitirse viewed_sensitive'
        );
    }
}
