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
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * El checksum de `documents.checksum` debe ser sha256 hex del binario subido.
 * Imprescindible para detectar corrupción y para verificar integridad ante
 * una restauración desde backup (CLAUDE.md sec. 12).
 */
class DocumentChecksumTest extends TestCase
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

    public function test_documents_checksum_es_sha256_del_binario(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        // Construimos un fichero con contenido conocido en disco temporal y
        // calculamos su sha256 esperado.
        $contents = "%PDF-1.4\nLex test contents\n%%EOF\n";
        $tmp = tempnam(sys_get_temp_dir(), 'lex_checksum_');
        file_put_contents($tmp, $contents);

        $expected = hash('sha256', $contents);

        $upload = new UploadedFile(
            $tmp,
            'demanda.pdf',
            'application/pdf',
            null,
            true
        );

        $this->actingAs($admin)
            ->post(route('documents.store', $case), [
                'file' => $upload,
                'title' => 'Documento con checksum',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        $document = Document::query()
            ->where('case_id', $case->id)
            ->latest('id')->firstOrFail();

        self::assertSame(
            $expected,
            $document->checksum,
            'El checksum almacenado debe ser sha256 hex del contenido subido'
        );
    }
}
