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
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * GET /documentos/{document} — ficha de documento (Inertia).
 *
 * Cubre: render con versiones y permisos, autorización denegada y
 * auditoría document.viewed solo para muy_confidencial+.
 */
class DocumentShowControllerTest extends TestCase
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

    private function makeDocument(User $owner, string $level = 'normal'): Document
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
            'confidentiality_level' => $level,
            'ocr_status' => OcrStatus::Done->value,
            'current_version' => 1,
        ]);

        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => 1,
            'uploaded_by' => $owner->id,
            'storage_disk' => 'local_private',
            'storage_path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => 4,
            'checksum' => hash('sha256', 'fake'),
            'change_note' => 'inicial',
        ]);

        return $document;
    }

    public function test_show_renders_inertia_with_versions_and_permissions(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $this->actingAs($owner)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('documents/show')
                ->where('document.id', $document->id)
                ->has('versions', 1)
                ->where('permissions.canDownload', true)
                ->where('permissions.canDelete', true)
            );
    }

    public function test_show_denied_for_non_responsible(): void
    {
        $owner = $this->admin();
        $document = $this->makeDocument($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruso)
            ->get(route('documents.show', $document))
            ->assertForbidden();
    }

    public function test_show_audits_viewed_only_for_muy_confidencial(): void
    {
        $owner = $this->admin();

        $normal = $this->makeDocument($owner, ConfidentialityLevel::Normal->value);
        AuditLog::query()->where('action', AuditAction::DocumentViewed->value)->delete();
        $this->actingAs($owner)->get(route('documents.show', $normal))->assertOk();
        self::assertSame(0, AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $normal->id)->count());

        $secret = $this->makeDocument($owner, ConfidentialityLevel::MuyConfidencial->value);
        $this->actingAs($owner)->get(route('documents.show', $secret))->assertOk();
        self::assertNotNull(AuditLog::query()
            ->where('action', AuditAction::DocumentViewed->value)
            ->where('entity_id', $secret->id)
            ->latest('id')->first());
    }
}
