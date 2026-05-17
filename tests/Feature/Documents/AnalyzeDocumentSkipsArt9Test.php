<?php

namespace Tests\Feature\Documents;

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
 * Filtro Art. 9 RGPD (B1): el analizador IA NUNCA recibe documentos cuyo
 * nivel de confidencialidad efectiva esté en `analyzer_skip_levels`.
 *
 * Estrategia: registramos un fake del adaptador en el container que cuenta
 * cuántas veces ha sido invocado. Si el filtro funciona, el contador queda
 * a cero para `especialmente_protegido` y a uno para `normal`/`muy_confidencial`.
 */
class AnalyzeDocumentSkipsArt9Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');

        // Configuración común: el adaptador NO debe ser el Null real, debe
        // registrarse el fake antes de que el job lo resuelva via container.
        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', 'test-key');
        Config::set('lex.documents.analyzer_skip_levels', [
            ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);
    }

    private function bindFakeAnalyzer(): SpyAnalyzer
    {
        $spy = new SpyAnalyzer;
        $this->app->instance(DocumentAnalysisServiceInterface::class, $spy);

        return $spy;
    }

    private function createDocument(string $level): Document
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        // Inserto el binario falso en el disco fake para que cualquier
        // intento de lectura no falle.
        $year = (int) now()->format('Y');
        $caseId = str_pad((string) $case->id, 5, '0', STR_PAD_LEFT);
        $uuid = (string) Str::uuid();
        $path = "cases/{$year}/{$caseId}/documents/{$uuid}/v1.pdf";
        Storage::disk('local_private')->put($path, 'fake-pdf-bytes');

        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'confidentiality_level' => $level,
            'ocr_status' => OcrStatus::Pending->value,
            'current_version' => 1,
        ]);

        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => 1,
            'uploaded_by' => $admin->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => 14,
            'checksum' => hash('sha256', 'fake-pdf-bytes'),
            'change_note' => null,
        ]);

        return $document;
    }

    public function test_especialmente_protegido_does_not_invoke_analyzer(): void
    {
        $spy = $this->bindFakeAnalyzer();
        $document = $this->createDocument(ConfidentialityLevel::EspecialmenteProtegido->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        AuditLog::query()->where('action', 'like', 'document.ocr_%')->delete();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        self::assertSame(0, $spy->calls, 'El analyzer NO debe invocarse para Art. 9');

        $document->refresh();
        self::assertSame(
            OcrStatus::Skipped->value,
            $document->ocr_status->value,
            'El documento Art. 9 debe quedar en skipped'
        );
        self::assertNull($document->ocr_text, 'No debe haber ocr_text');

        // No se persiste metadata IA para documentos Art. 9.
        self::assertEmpty(
            (array) ($document->metadata ?? []),
            'No debe persistirse metadata IA para Art. 9'
        );
    }

    public function test_normal_invokes_analyzer(): void
    {
        $spy = $this->bindFakeAnalyzer();
        $document = $this->createDocument(ConfidentialityLevel::Normal->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        self::assertSame(1, $spy->calls, 'El analyzer SÍ debe invocarse para `normal`');
    }

    public function test_muy_confidencial_invokes_analyzer_when_not_in_skip_list(): void
    {
        $spy = $this->bindFakeAnalyzer();
        $document = $this->createDocument(ConfidentialityLevel::MuyConfidencial->value);
        $version = $document->versions()->where('version', 1)->firstOrFail();

        (new AnalyzeDocumentJob($version->id))->handle(
            app(DocumentAnalysisServiceInterface::class),
            app(AuditLogger::class),
        );

        self::assertSame(
            1,
            $spy->calls,
            'muy_confidencial NO está en skip list por defecto, el analyzer SÍ se invoca'
        );
    }
}

/**
 * Spy que cuenta llamadas al analyzer y devuelve un resultado vacío.
 * Reside en el mismo archivo de test para no contaminar `app/`.
 */
class SpyAnalyzer implements DocumentAnalysisServiceInterface
{
    public int $calls = 0;

    public function analyze(DocumentVersion $version): DocumentAnalysisResult
    {
        $this->calls++;

        return new DocumentAnalysisResult(
            text: 'spy-text',
            metadata: [],
            suggestedType: null,
            confidence: 1.0,
        );
    }

    public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
    {
        $this->calls++;

        return new DocumentAnalysisResult(
            text: 'spy-text',
            metadata: [],
            suggestedType: null,
            confidence: 1.0,
        );
    }
}
