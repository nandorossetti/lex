<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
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
 * Si `lex.documents.analyzer` está en 'null' (modo gratuito por defecto),
 * el job no debe llamar a Anthropic ni quedar en error: marca el documento
 * como `ocr_status='skipped'` y deja `ocr_text=null`.
 *
 * QUEUE_CONNECTION=sync en phpunit.xml, así que el dispatch ejecuta el job
 * de forma inline: tras el upload, la BD ya refleja el estado final.
 */
class OcrJobUsesNullAnalyzerWhenNoApiKeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    public function test_null_analyzer_marks_document_as_skipped_without_calling_anthropic(): void
    {
        Config::set('lex.documents.analyzer', 'null');
        Config::set('services.anthropic.api_key', null);

        // Cualquier llamada saliente fallaría el test si se intentara.
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response('NO DEBERÍA LLAMAR', 500),
        ]);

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

        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        self::assertSame('skipped', $document->ocr_status->value, 'OCR status debe ser skipped');
        self::assertNull($document->ocr_text, 'ocr_text debe ser null cuando se omite el análisis');

        Http::assertNothingSent();
    }
}
