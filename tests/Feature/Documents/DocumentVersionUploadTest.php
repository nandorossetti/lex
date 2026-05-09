<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\UserRole;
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
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Versionado de documentos (sec. 7.9 + plan Fase 4).
 *
 *  - El primer upload crea Document con version=1 y document_versions[v=1].
 *  - POST /documentos/{document}/versiones crea v=2:
 *      * `documents.current_version` pasa a 2.
 *      * `documents.size_bytes` y `documents.checksum` se actualizan al nuevo
 *        binario (siempre apuntan a la versión actual).
 *      * `document_versions` tiene 2 filas (v=1, v=2) para el mismo doc.
 *  - Audita `document.version_uploaded`.
 */
class DocumentVersionUploadTest extends TestCase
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

    public function test_uploading_new_version_increments_current_version_and_audits(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        // V1
        $v1Contents = "%PDF-1.4\nv1\n%%EOF\n";
        $tmp1 = tempnam(sys_get_temp_dir(), 'lex_v1_');
        file_put_contents($tmp1, $v1Contents);

        $this->post(route('documents.store', $case), [
            'file' => new UploadedFile($tmp1, 'demanda.pdf', 'application/pdf', null, true),
            'title' => 'Demanda',
            'document_type' => 'demanda',
        ])->assertRedirect();

        $document = Document::query()->where('case_id', $case->id)->latest('id')->firstOrFail();
        self::assertSame(1, (int) $document->current_version);

        AuditLog::query()->where('action', AuditAction::DocumentVersionUploaded->value)->delete();

        // V2 — distinto contenido para que cambien checksum y size.
        $v2Contents = "%PDF-1.4\nversion 2 content modified\n%%EOF\n";
        $tmp2 = tempnam(sys_get_temp_dir(), 'lex_v2_');
        file_put_contents($tmp2, $v2Contents);

        $this->post(route('document-versions.store', $document), [
            'file' => new UploadedFile($tmp2, 'demanda.pdf', 'application/pdf', null, true),
            'change_note' => 'Versión revisada con correcciones del cliente',
        ])->assertRedirect();

        $document->refresh();

        self::assertSame(2, (int) $document->current_version, 'current_version debe ser 2');
        self::assertSame(strlen($v2Contents), (int) $document->size_bytes, 'size_bytes debe reflejar v2');
        self::assertSame(
            hash('sha256', $v2Contents),
            $document->checksum,
            'checksum debe reflejar el contenido de v2'
        );

        $versions = DocumentVersion::query()
            ->where('document_id', $document->id)
            ->orderBy('version')
            ->get();

        self::assertCount(2, $versions, 'document_versions debe tener 2 filas');
        self::assertSame([1, 2], $versions->pluck('version')->map(fn ($v) => (int) $v)->all());

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentVersionUploaded->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.version_uploaded audit no registrado');
    }
}
