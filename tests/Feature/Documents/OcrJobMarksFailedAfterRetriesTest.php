<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Si Anthropic devuelve 5xx repetidamente, el job debe marcar el documento
 * como `ocr_status='failed'` después de agotar reintentos (tries=3 según
 * config/lex.php `analyzer_max_retries`) y registrar `document.ocr_failed`.
 *
 * Estrategia:
 *  - Subimos doc con `Bus::fake([AnalyzeDocumentJob::class])` para evitar
 *    ejecutar el job durante el upload.
 *  - Después llamamos al job manualmente 3 veces simulando reintentos.
 *  - El último fallo debe llevar a `failed()` (handler de Laravel) y dejar
 *    el documento en estado `failed`.
 */
class OcrJobMarksFailedAfterRetriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    public function test_after_max_retries_document_is_marked_failed_and_audited(): void
    {
        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', 'test-key');
        Config::set('lex.documents.analyzer_max_retries', 3);

        Http::fake([
            'api.anthropic.com/*' => Http::response('boom', 500),
        ]);

        // Subida sin ejecutar el job (lo lanzamos a mano para simular retries).
        Bus::fake([AnalyzeDocumentJob::class]);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('documents.store', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
                'title' => 'Demanda',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        /** @var Document $document */
        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        $version = DocumentVersion::query()
            ->where('document_id', $document->id)
            ->where('version', 1)
            ->firstOrFail();

        AuditLog::query()->where('action', AuditAction::DocumentOcrFailed->value)->delete();

        // Ahora ejecutamos el job manualmente. Reintentamos hasta `tries`
        // capturando excepciones (lo que un worker real hace). En el último
        // intento, llamamos a `failed()` con la excepción acumulada para
        // simular el comportamiento de Laravel cuando se agotan reintentos.
        $tries = 3;
        $lastException = null;

        for ($attempt = 1; $attempt <= $tries; $attempt++) {
            try {
                /** @var AnalyzeDocumentJob $job */
                $job = new AnalyzeDocumentJob($version->id);
                $job->handle();
            } catch (\Throwable $e) {
                $lastException = $e;
            }
        }

        // Tras agotar reintentos, Laravel invoca `failed($exception)`.
        if ($lastException !== null) {
            $job = new AnalyzeDocumentJob($version->id);
            if (method_exists($job, 'failed')) {
                $job->failed($lastException);
            }
        }

        $document->refresh();

        self::assertSame(
            'failed',
            $document->ocr_status->value,
            'Tras agotar reintentos, OCR debe quedar en failed'
        );

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrFailed->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.ocr_failed audit no registrado');
    }
}
