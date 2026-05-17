<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Documents\DocumentAnalysisResult;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Documents\NullDocumentAnalyzer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * POST /expedientes/{case}/documentos/analizar — preview de análisis IA
 * sobre un binario aún no persistido.
 *
 * Cubre: autorización denegada, validación, skip_mime, analyzer null,
 * éxito con metadata, fallback de título por identificador, parseo de
 * fechas en español y fallo del analyzer (422).
 */
class AnalyzeUploadControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
        Bus::fake();

        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', 'test-key');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function caseFor(User $owner): LegalCase
    {
        $client = Client::factory()->create();

        return LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $owner->id,
        ]);
    }

    private function bindAnalyzer(array $metadata, ?string $suggestedType, string $text = 'Texto IA'): void
    {
        $this->app->instance(DocumentAnalysisServiceInterface::class, new class($metadata, $suggestedType, $text) implements DocumentAnalysisServiceInterface
        {
            public function __construct(
                private array $metadata,
                private ?string $suggestedType,
                private string $text,
            ) {}

            public function analyze(DocumentVersion $version): DocumentAnalysisResult
            {
                return new DocumentAnalysisResult($this->text, $this->metadata, $this->suggestedType, 0.9);
            }

            public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
            {
                return new DocumentAnalysisResult($this->text, $this->metadata, $this->suggestedType, 0.9);
            }
        });
    }

    public function test_unauthenticated_is_redirected(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $this->post(route('documents.analyze-upload', $case), [
            'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('login'));
    }

    public function test_abogado_no_responsable_obtiene_403(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruso)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();
    }

    public function test_validation_requires_file(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $this->actingAs($owner)
            ->postJson(route('documents.analyze-upload', $case), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_skip_mime_returns_ok_false(): void
    {
        Config::set('lex.documents.analyzer_skip_mimes', ['text/plain']);

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->createWithContent('nota.txt', 'hola'),
            ])
            ->assertOk()
            ->assertJson(['ok' => false, 'reason' => 'skip_mime']);
    }

    public function test_null_analyzer_returns_analyzer_disabled(): void
    {
        $this->app->instance(DocumentAnalysisServiceInterface::class, new NullDocumentAnalyzer);

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 10, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJson(['ok' => false, 'reason' => 'analyzer_disabled']);
    }

    public function test_success_returns_ia_metadata_with_title_and_spanish_date(): void
    {
        $this->bindAnalyzer([
            'title' => 'Demanda de reclamación de cantidad',
            'summary' => 'Se reclama el pago de 1.500 euros. Más texto que no entra en el título.',
            'suggested_status' => 'final',
            'document_date' => '22 de abril de 2026',
            'fechas' => ['2020-01-01'],
        ], 'demanda', 'OCR completo aquí');

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $response = $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('subida.pdf', 10, 'application/pdf'),
            ]);

        $response->assertOk()->assertJson([
            'ok' => true,
            'title' => 'Demanda de reclamación de cantidad',
            'document_type' => 'demanda',
            'status' => 'final',
            'document_date' => '2026-04-22',
            'ocr_text' => 'OCR completo aquí',
        ]);
    }

    public function test_identifier_like_title_falls_back_to_summary(): void
    {
        $this->bindAnalyzer([
            'title' => '2026_0000158_DIP_REMITIENDO_OFICIO',
            'summary' => 'Oficio remitido por el juzgado solicitando documentación. Detalle extra.',
            'fechas' => ['15/03/2026'],
        ], 'escrito');

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $response = $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('lexnet.pdf', 10, 'application/pdf'),
            ]);

        $response->assertOk();
        $json = $response->json();
        self::assertSame('Oficio remitido por el juzgado solicitando documentación.', $json['title']);
        // document_date proviene del fallback de `fechas` (dd/mm/yyyy).
        self::assertSame('2026-03-15', $json['document_date']);
    }

    public function test_no_title_no_summary_falls_back_to_filename(): void
    {
        $this->bindAnalyzer([
            'fechas' => ['no es fecha'],
        ], null);

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $response = $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('contrato-arras.pdf', 10, 'application/pdf'),
            ]);

        $response->assertOk();
        $json = $response->json();
        self::assertSame('contrato-arras', $json['title']);
        self::assertNull($json['document_date']);
        self::assertNull($json['document_type']);
    }

    public function test_analyzer_exception_returns_422(): void
    {
        $this->app->instance(DocumentAnalysisServiceInterface::class, new class implements DocumentAnalysisServiceInterface
        {
            public function analyze(DocumentVersion $version): DocumentAnalysisResult
            {
                throw new RuntimeException('boom');
            }

            public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
            {
                throw new RuntimeException('boom IA');
            }
        });

        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $this->actingAs($owner)
            ->post(route('documents.analyze-upload', $case), [
                'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'reason' => 'analyzer_error']);
    }
}
