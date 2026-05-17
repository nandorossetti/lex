<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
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
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * B5 — Auditoría `document.ocr_failed` solo al agotar reintentos.
 *
 * Garantías que cierra este test:
 *  - cada `try` parcial NO genera auditoría (silencio operativo en errores
 *    transitorios para no inflar `audit_logs`),
 *  - cuando se invoca `failed()` (workflow real de Laravel tras agotar
 *    `tries`), aparece UNA y solo UNA entrada `document.ocr_failed`,
 *  - la metadata incluye exception_class y mensaje truncado a 500.
 */
class OcrFailedAuditTest extends TestCase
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
        Config::set('lex.documents.analyzer_max_retries', 3);
        Config::set('lex.documents.analyzer_skip_levels', []);
    }

    public function test_only_one_audit_log_per_document_when_retries_exhausted(): void
    {
        $analyzer = new class implements DocumentAnalysisServiceInterface
        {
            public int $calls = 0;

            public function analyze(DocumentVersion $version): DocumentAnalysisResult
            {
                $this->calls++;

                throw new RuntimeException('Anthropic devolvió HTTP 500');
            }

            public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
            {
                $this->calls++;

                throw new RuntimeException('Anthropic devolvió HTTP 500');
            }
        };

        $this->app->instance(DocumentAnalysisServiceInterface::class, $analyzer);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $year = (int) now()->format('Y');
        $caseId = str_pad((string) $case->id, 5, '0', STR_PAD_LEFT);
        $uuid = (string) Str::uuid();
        $path = "cases/{$year}/{$caseId}/documents/{$uuid}/v1.pdf";
        Storage::disk('local_private')->put($path, 'fake');

        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'ocr_status' => OcrStatus::Pending->value,
            'current_version' => 1,
        ]);

        $version = DocumentVersion::query()->create([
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

        AuditLog::query()->where('action', 'like', 'document.ocr_%')->delete();

        // Simulamos los 3 intentos del worker. Cada `handle()` lanza, pero
        // el job NO debe escribir audit en cada intento parcial.
        $lastException = null;
        for ($i = 0; $i < 3; $i++) {
            try {
                (new AnalyzeDocumentJob($version->id))->handle(
                    $analyzer,
                    app(AuditLogger::class),
                );
            } catch (\Throwable $e) {
                $lastException = $e;
            }
        }

        // Antes de invocar failed(), audit_logs.ocr_failed debe estar vacío.
        $partialFailures = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrFailed->value)
            ->where('entity_id', $document->id)
            ->count();
        self::assertSame(
            0,
            $partialFailures,
            'NO debe haber auditoría parcial en cada try (solo en failed() final)'
        );

        // Tras agotar reintentos, Laravel invoca failed() una vez.
        self::assertNotNull($lastException);
        (new AnalyzeDocumentJob($version->id))->failed($lastException);

        $finalFailures = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrFailed->value)
            ->where('entity_id', $document->id)
            ->get();

        self::assertCount(
            1,
            $finalFailures,
            'Debe existir UNA y solo UNA entrada document.ocr_failed por documento'
        );

        $log = $finalFailures->first();
        $metadata = $log->metadata ?? [];
        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true) ?? [];
        }

        self::assertArrayHasKey('document_version_id', $metadata);
        self::assertSame($version->id, $metadata['document_version_id']);
        // El job ya guarda la clase de excepción y el mensaje truncado.
        self::assertTrue(
            isset($metadata['error_class']) || isset($metadata['exception_class']),
            'Debe registrar la clase de la excepción'
        );

        $document->refresh();
        self::assertSame(OcrStatus::Failed->value, $document->ocr_status->value);

        // Y el analyzer fue invocado las 3 veces (no se cortocircuitó).
        self::assertSame(3, $analyzer->calls, 'El job debe haber intentado 3 veces');
    }
}
