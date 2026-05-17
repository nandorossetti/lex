<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\OcrStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * GET /documentos/{document}/preview — vista previa inline.
 *
 * Cubre: éxito (headers no-store, sin attachment), autorización denegada,
 * versión inexistente (404), versión anterior servida, y auditoría
 * document.viewed solo para muy_confidencial+.
 */
class PreviewControllerTest extends TestCase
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

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function makeDocument(User $owner, string $level = 'normal', int $currentVersion = 1): Document
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $owner->id,
        ]);

        $path = 'cases/test/'.Str::uuid().'/v'.$currentVersion.'.pdf';
        Storage::disk('local_private')->put($path, '%PDF-1.4 fake bytes');

        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $owner->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'confidentiality_level' => $level,
            'ocr_status' => OcrStatus::Skipped->value,
            'current_version' => $currentVersion,
            'size_bytes' => 999999,
        ]);

        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => $currentVersion,
            'uploaded_by' => $owner->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => 999999,
            'checksum' => hash('sha256', 'fake'),
            'change_note' => null,
        ]);

        return $document;
    }

    public function test_preview_streams_with_no_store_and_without_attachment(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $response = $this->actingAs($owner)->get(route('documents.preview', $document));

        $response->assertOk();
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', strtolower((string) $response->headers->get('Cache-Control')));
        self::assertStringNotContainsString('attachment', strtolower((string) $response->headers->get('Content-Disposition')));
        // Content-Length tomado del disco real, no del modelo (999999).
        self::assertSame((string) strlen('%PDF-1.4 fake bytes'), $response->headers->get('Content-Length'));
    }

    public function test_preview_denied_for_non_responsible(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruso)
            ->get(route('documents.preview', $document))
            ->assertForbidden();
    }

    /**
     * HALLAZGO (no bloqueante): a diferencia de DownloadController, el
     * PreviewController NO registra `document.access_denied` cuando la
     * policy `view` rechaza. El stream de preview es un vector de
     * exfiltración equivalente a la descarga; conviene auditar también
     * los intentos denegados de preview. Documentamos el gap fijando el
     * comportamiento actual: tras un 403 NO hay audit access_denied.
     */
    public function test_preview_denied_does_not_audit_access_denied_gap(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        AuditLog::query()->where('action', AuditAction::DocumentAccessDenied->value)->delete();

        $this->actingAs($intruso)
            ->get(route('documents.preview', $document))
            ->assertForbidden();

        self::assertSame(
            0,
            AuditLog::query()
                ->where('action', AuditAction::DocumentAccessDenied->value)
                ->where('entity_id', $document->id)->count(),
            'Comportamiento actual: preview denegada no audita (gap a reportar)'
        );
    }

    public function test_preview_unknown_version_returns_404(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner, currentVersion: 2);

        $this->actingAs($owner)
            ->get(route('documents.preview', $document).'?version=99')
            ->assertNotFound();
    }

    public function test_preview_serves_previous_version(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner, currentVersion: 2);

        $oldPath = 'cases/test/'.Str::uuid().'/v1.pdf';
        Storage::disk('local_private')->put($oldPath, 'OLD-CONTENT-V1');
        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => 1,
            'uploaded_by' => $owner->id,
            'storage_disk' => 'local_private',
            'storage_path' => $oldPath,
            'mime_type' => 'application/pdf',
            'size_bytes' => 14,
            'checksum' => hash('sha256', 'old'),
            'change_note' => 'inicial',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('documents.preview', $document).'?version=1');

        $response->assertOk();
        self::assertSame((string) strlen('OLD-CONTENT-V1'), $response->headers->get('Content-Length'));
    }

    public function test_preview_audits_viewed_only_for_muy_confidencial(): void
    {
        $owner = $this->admin();

        $normal = $this->makeDocument($owner, ConfidentialityLevel::Normal->value);
        AuditLog::query()->where('action', AuditAction::DocumentViewed->value)->delete();
        $this->actingAs($owner)->get(route('documents.preview', $normal))->assertOk();
        self::assertSame(0, AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $normal->id)->count());

        $secret = $this->makeDocument($owner, ConfidentialityLevel::MuyConfidencial->value);
        $this->actingAs($owner)->get(route('documents.preview', $secret))->assertOk();
        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $secret->id)
            ->latest('id')->first();
        self::assertNotNull($log, 'muy_confidencial debe auditar document.viewed');
    }
}
