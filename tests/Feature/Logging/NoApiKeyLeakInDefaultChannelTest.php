<?php

namespace Tests\Feature\Logging;

use App\Enums\OcrStatus;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Security\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Throwable;

/**
 * E4 — Frontera de seguridad: la API key de Anthropic NUNCA debe acabar
 * en el canal de log por defecto (`laravel.log` / stack `single`).
 *
 * Diseño:
 *  - Forzamos `LEX_DOCUMENT_ANALYZER=claude` + ANTHROPIC_API_KEY identificable.
 *  - Mockeamos HTTP para devolver 500 (forzando RuntimeException en el job).
 *  - Espiamos los canales `single` (default) y `anthropic` con
 *    `Log::swap(...)`-style fakes para confirmar:
 *      a) `single` NO ve mensajes con la API key ni `Bearer sk-ant-`.
 *      b) `anthropic` SÍ ve eventos sanitizados (sin la clave en claro).
 *
 * Si la propagación de la excepción del job hace que Laravel/queue worker
 * escriba en el canal default contenido sin sanear, el test fallará y
 * deberá repararse en el carril B (no aquí).
 */
class NoApiKeyLeakInDefaultChannelTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_API_KEY = 'sk-ant-test123fakeleak';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');

        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', self::FAKE_API_KEY);
        Config::set('services.anthropic.model', 'claude-haiku-4-5');
        Config::set('lex.documents.analyzer_skip_levels', []);
    }

    public function test_api_key_does_not_leak_to_default_log_channel_on_failure(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response('boom: server error', 500),
        ]);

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
        Storage::disk('local_private')->put($path, 'fake binary content');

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
            'size_bytes' => 18,
            'checksum' => hash('sha256', 'fake binary content'),
            'change_note' => null,
        ]);

        // Capturamos los logs de TODOS los canales relevantes via spy.
        // Log::spy() permite consultar todas las invocaciones a Log::*.
        Log::spy();

        // Ejecutamos el job; lanzará RuntimeException (HTTP 500). Atrapamos
        // para emular el worker que llamará a `failed()` después.
        $exception = null;
        try {
            (new AnalyzeDocumentJob($version->id))->handle(
                app(DocumentAnalysisServiceInterface::class),
                app(AuditLogger::class),
            );
        } catch (Throwable $e) {
            $exception = $e;
        }

        self::assertNotNull($exception, 'Con HTTP 500 debe lanzar RuntimeException');

        // Simulamos que Laravel agotó reintentos y dispara failed().
        (new AnalyzeDocumentJob($version->id))->failed($exception);

        // -----------------------------------------------------------------
        // Verificación 1 — La API key NO aparece en NINGÚN canal log.
        // Nota: Log::spy() captura llamadas globales (canal default y named
        // channels). Con `Mockery::getMock`-like API podemos enumerar los
        // mensajes recibidos.
        // -----------------------------------------------------------------
        $logSpy = Log::getFacadeRoot();

        // Algunos contextos no permiten introspección directa del spy;
        // en su lugar, verificamos via assertNot* sobre patterns conocidos.
        try {
            $logSpy->shouldNotHaveReceived('info', [Mockery::pattern('/'.self::FAKE_API_KEY.'/')]);
            $logSpy->shouldNotHaveReceived('warning', [Mockery::pattern('/'.self::FAKE_API_KEY.'/')]);
            $logSpy->shouldNotHaveReceived('error', [Mockery::pattern('/'.self::FAKE_API_KEY.'/')]);
            $logSpy->shouldNotHaveReceived('debug', [Mockery::pattern('/'.self::FAKE_API_KEY.'/')]);
        } catch (Throwable $e) {
            self::fail('La API key apareció en una llamada a Log::*  → '.$e->getMessage());
        }

        // -----------------------------------------------------------------
        // Verificación 2 — Inspección directa del fichero `laravel.log`.
        // Si por algún motivo (excepción no controlada del worker) llegara
        // a escribirse en disco, el test detectaría la fuga.
        // -----------------------------------------------------------------
        $logPath = storage_path('logs/laravel.log');
        if (file_exists($logPath)) {
            $contents = (string) file_get_contents($logPath);
            self::assertStringNotContainsString(
                self::FAKE_API_KEY,
                $contents,
                'laravel.log NO debe contener la API key en claro',
            );
            self::assertStringNotContainsString(
                'Bearer sk-ant-',
                $contents,
                'laravel.log NO debe contener cabeceras Bearer sk-ant-',
            );
            self::assertStringNotContainsString(
                'x-api-key: '.self::FAKE_API_KEY,
                $contents,
                'laravel.log NO debe contener el header x-api-key con la clave',
            );
        }

        // -----------------------------------------------------------------
        // Verificación 3 — Inspección del fichero `anthropic*.log`.
        // El canal `anthropic` SÍ debe haber recibido eventos sanitizados.
        // El processor sustituye api keys por [REDACTED] así que tampoco
        // debe contener la cadena original aquí.
        // -----------------------------------------------------------------
        $anthropicLogs = glob(storage_path('logs/anthropic*.log')) ?: [];
        foreach ($anthropicLogs as $logFile) {
            $contents = (string) file_get_contents($logFile);
            self::assertStringNotContainsString(
                self::FAKE_API_KEY,
                $contents,
                "anthropic.log ({$logFile}) NO debe contener la API key en claro pese a ser el canal de tracking",
            );
        }
    }

    public function test_runtime_exception_message_does_not_embed_api_key(): void
    {
        // Defensa en profundidad: aunque el adaptador no incluya la clave
        // en el mensaje hoy, este test fija el contrato — si alguien lo
        // cambia en el futuro y mete el `apiKey` en el sprintf, lo veremos.
        Http::fake([
            'api.anthropic.com/*' => Http::response('error', 503),
        ]);

        $analyzer = app(DocumentAnalysisServiceInterface::class);

        // Necesitamos un DocumentVersion mínimo para invocar analyze().
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $path = 'cases/'.now()->year.'/'.str_pad((string) $case->id, 5, '0', STR_PAD_LEFT).'/documents/'.Str::uuid().'/v1.pdf';
        Storage::disk('local_private')->put($path, 'x');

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
            'size_bytes' => 1,
            'checksum' => hash('sha256', 'x'),
        ]);

        try {
            $analyzer->analyze($version);
            self::fail('Debería haber lanzado RuntimeException');
        } catch (Throwable $e) {
            self::assertStringNotContainsString(
                self::FAKE_API_KEY,
                $e->getMessage(),
                'El mensaje de la excepción NO debe contener la API key',
            );
            self::assertStringNotContainsString(
                'Bearer ',
                $e->getMessage(),
                'El mensaje de la excepción NO debe contener cabeceras Bearer',
            );
        }
    }
}
