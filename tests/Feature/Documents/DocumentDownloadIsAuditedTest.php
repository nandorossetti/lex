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
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * GET /documentos/{document}/descargar
 *  - Devuelve 200.
 *  - Header `Content-Disposition: attachment` (para forzar descarga).
 *  - Header `Cache-Control: no-store` (CLAUDE.md sec. 12: documentos sensibles
 *    no se cachean en el navegador).
 *  - Audita `document.downloaded` con entity_id=document.id y user_id=auth.id.
 */
class DocumentDownloadIsAuditedTest extends TestCase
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

    public function test_download_returns_attachment_with_no_store_and_records_audit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        // Subir documento con el flujo HTTP real (queremos un Document creado).
        $this->actingAs($admin)
            ->post(route('documents.store', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 50, 'application/pdf'),
                'title' => 'Demanda',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        $document = Document::query()->where('case_id', $case->id)->latest('id')->firstOrFail();

        AuditLog::query()->where('action', AuditAction::DocumentDownloaded->value)->delete();

        $response = $this->actingAs($admin)
            ->get(route('documents.download', $document));

        $response->assertOk();

        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringContainsString(
            'attachment',
            strtolower($disposition),
            'descarga debe usar Content-Disposition: attachment'
        );

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString(
            'no-store',
            $cacheControl,
            'descarga debe forzar Cache-Control: no-store'
        );

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentDownloaded->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.downloaded audit no registrado');
        self::assertSame($admin->id, $log->user_id);
    }
}
