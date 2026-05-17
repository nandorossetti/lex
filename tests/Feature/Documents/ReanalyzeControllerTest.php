<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\OcrStatus;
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
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * POST /documentos/{document}/analizar — relanza el análisis IA.
 *
 * Cubre: éxito (reset a pending + job + audit), autorización denegada y
 * backfill de DocumentVersion ausente.
 */
class ReanalyzeControllerTest extends TestCase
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

    private function makeDocument(User $owner, bool $withVersion = true): Document
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $owner->id,
        ]);

        $path = 'cases/test/'.Str::uuid().'/v1.pdf';
        Storage::disk('local_private')->put($path, 'fake');

        $document = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $owner->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'ocr_status' => OcrStatus::Done->value,
            'current_version' => 1,
        ]);

        if ($withVersion) {
            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version' => 1,
                'uploaded_by' => $owner->id,
                'storage_disk' => 'local_private',
                'storage_path' => $path,
                'mime_type' => 'application/pdf',
                'size_bytes' => 4,
                'checksum' => hash('sha256', 'fake'),
                'change_note' => null,
            ]);
        }

        return $document;
    }

    public function test_reanalyze_resets_status_dispatches_job_and_audits(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        AuditLog::query()->where('action', AuditAction::DocumentOcrCompleted->value)->delete();

        $this->actingAs($owner)
            ->post(route('documents.reanalyze', $document))
            ->assertRedirect()
            ->assertSessionHas('status');

        self::assertSame(OcrStatus::Pending->value, $document->fresh()->ocr_status->value);

        Bus::assertDispatched(AnalyzeDocumentJob::class);

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentOcrCompleted->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log);
        self::assertSame('manual_reanalyze', $log->metadata['reason'] ?? null);
        self::assertSame($owner->id, $log->user_id);
    }

    public function test_reanalyze_backfills_missing_document_version(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner, withVersion: false);

        self::assertSame(0, $document->versions()->count());

        $this->actingAs($owner)
            ->post(route('documents.reanalyze', $document))
            ->assertRedirect();

        self::assertSame(1, $document->versions()->where('version', 1)->count());
        Bus::assertDispatched(AnalyzeDocumentJob::class);
    }

    public function test_abogado_no_responsable_obtiene_403(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruso)
            ->post(route('documents.reanalyze', $document))
            ->assertForbidden();

        self::assertSame(OcrStatus::Done->value, $document->fresh()->ocr_status->value);
        Bus::assertNotDispatched(AnalyzeDocumentJob::class);
    }
}
