<?php

namespace Tests\Feature\Documents;

use App\Actions\Documents\UploadNewVersion;
use App\Enums\OcrStatus;
use App\Enums\UserRole;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura directa de App\Actions\Documents\UploadNewVersion incluyendo las
 * ramas de error: documento sin caso, UUID resuelto vía metadata vs path, y
 * documento legado sin UUID resoluble.
 */
class UploadNewVersionActionTest extends TestCase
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

    private function uploadedFile(string $contents): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lex_unv_');
        file_put_contents($tmp, $contents);

        return new UploadedFile($tmp, 'doc.pdf', 'application/pdf', null, true);
    }

    public function test_uuid_resolved_from_metadata_persists_and_dispatches_job(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $uuid = '11111111-2222-3333-4444-555555555555';
        $case = LegalCase::factory()->create();
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'current_version' => 1,
            'ocr_status' => OcrStatus::Done->value,
            'ocr_text' => 'texto previo',
            // path SIN uuid para forzar la rama metadata.document_uuid
            'storage_path' => 'cases/2026/00001/documents/legacy/v1.pdf',
            'metadata' => ['document_uuid' => $uuid],
        ]);

        $body = "%PDF-1.4\nnueva version metadata uuid\n%%EOF\n";
        $result = app(UploadNewVersion::class)($document, $this->uploadedFile($body), 'Nota cambio', $user);

        self::assertSame(2, (int) $result->current_version);
        self::assertSame(OcrStatus::Pending, $result->ocr_status);
        self::assertNull($result->ocr_text, 'ocr_text se resetea en nueva versión');
        self::assertSame(hash('sha256', $body), $result->checksum);
        self::assertStringContainsString("documents/{$uuid}/v2", (string) $result->storage_path);

        $version = DocumentVersion::query()->where('document_id', $document->id)->where('version', 2)->first();
        self::assertNotNull($version);
        self::assertSame('Nota cambio', $version->change_note);

        Bus::assertDispatched(AnalyzeDocumentJob::class);
    }

    public function test_uuid_resolved_from_storage_path_when_metadata_absent(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
        $case = LegalCase::factory()->create();
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'current_version' => 3,
            'storage_path' => "cases/2026/00007/documents/{$uuid}/v3.pdf",
            'metadata' => null,
        ]);

        $result = app(UploadNewVersion::class)($document, $this->uploadedFile('%PDF-1.4 v4'), 'rev', $user);

        self::assertSame(4, (int) $result->current_version);
        self::assertStringContainsString("documents/{$uuid}/v4", (string) $result->storage_path);
    }

    public function test_throws_when_document_has_no_case(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $document = Document::factory()->create(['case_id' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Documento sin caso asociado');

        app(UploadNewVersion::class)($document, $this->uploadedFile('x'), 'n', $user);
    }

    public function test_throws_for_legacy_document_without_resolvable_uuid(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create();
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'storage_path' => 'legacy/no-uuid-here/document.pdf',
            'metadata' => ['document_uuid' => 'not-a-uuid'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('UUID estable');

        app(UploadNewVersion::class)($document, $this->uploadedFile('x'), 'n', $user);
    }
}
