<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cuando el adaptador `claude` recibe respuesta válida de Anthropic, el job
 * debe:
 *   - poner `ocr_status='done'`,
 *   - guardar `ocr_text` con el texto extraído,
 *   - guardar `metadata.suggested_type` con la sugerencia de la IA,
 *   - registrar audit `document.ocr_completed`.
 *
 * No usamos `Bus::fake` porque queremos que el job se ejecute (sync queue).
 * Anthropic se mockea con `Http::fake`.
 */
class OcrJobMarksDoneOnSuccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    public function test_successful_claude_analysis_marks_document_done_and_audits(): void
    {
        Config::set('lex.documents.analyzer', 'claude');
        Config::set('services.anthropic.api_key', 'test-key');

        // Anthropic devuelve un único bloque `text` cuyo contenido es JSON
        // serializado. El analyzer debe parsearlo y mapearlo a campos.
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode([
                            'text' => 'Texto extraído del PDF',
                            'suggested_type' => 'demanda',
                            'metadata' => ['fecha' => '2026-01-01'],
                        ]),
                    ],
                ],
            ], 200),
        ]);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        AuditLog::query()->where('action', AuditAction::DocumentOcrCompleted->value)->delete();

        $this->actingAs($admin)
            ->post(route('documents.store', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
                'title' => 'Demanda',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        self::assertSame('done', $document->ocr_status->value, 'OCR status debe ser done');
        self::assertSame('Texto extraído del PDF', (string) $document->ocr_text);

        $metadata = is_array($document->metadata)
            ? $document->metadata
            : (json_decode((string) $document->metadata, true) ?? []);

        self::assertSame(
            'demanda',
            $metadata['suggested_type'] ?? null,
            'metadata.suggested_type debe contener la sugerencia de la IA'
        );

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrCompleted->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.ocr_completed audit no registrado');
    }
}
