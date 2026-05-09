<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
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
 * Patrón canónico de paths de almacenamiento (plan Fase 4 + ADR-0006):
 *
 *   cases/{Y}/{caseId}/documents/{uuid}/v{n}.{ext}
 *
 * El UUID es por documento (estable entre versiones), `n` es la versión,
 * y la extensión se deriva del mime real, no del nombre original (los
 * nombres se sanitizan o se ignoran en el path interno).
 *
 * Para v2 esperamos:
 *   - mismo segmento UUID que v1,
 *   - distinto segmento de versión (`v2.pdf` vs `v1.pdf`).
 */
class DocumentStoragePathTest extends TestCase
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

    public function test_storage_path_follows_canonical_pattern_for_v1_and_v2(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->post(route('documents.store', $case), [
            'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
            'title' => 'Demanda',
            'document_type' => 'demanda',
        ])->assertRedirect();

        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        $year = (int) now()->format('Y');

        $patternV1 = sprintf(
            '#^cases/%d/%d/documents/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/v1\.pdf$#i',
            $year,
            $case->id,
        );

        self::assertMatchesRegularExpression(
            $patternV1,
            (string) $document->storage_path,
            'storage_path de v1 no sigue el patrón canónico'
        );

        // Capturamos el segmento UUID para reusarlo en v2.
        preg_match(
            '#^cases/\d+/\d+/documents/(?P<uuid>[a-f0-9-]{36})/v1\.pdf$#i',
            (string) $document->storage_path,
            $matches,
        );
        $uuid = $matches['uuid'] ?? null;
        self::assertNotNull($uuid, 'no se pudo extraer el segmento UUID del path v1');

        // Subir v2.
        $this->post(route('document-versions.store', $document), [
            'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
            'change_note' => 'v2',
        ])->assertRedirect();

        $v2 = DocumentVersion::query()
            ->where('document_id', $document->id)
            ->where('version', 2)
            ->firstOrFail();

        $expectedV2 = sprintf(
            'cases/%d/%d/documents/%s/v2.pdf',
            $year,
            $case->id,
            $uuid,
        );

        self::assertSame(
            $expectedV2,
            (string) $v2->storage_path,
            'v2 debe vivir en el mismo directorio UUID que v1, con sufijo v2'
        );
    }
}
