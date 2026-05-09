<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
use App\Models\Client;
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
 * Validaciones de subida (StoreDocumentRequest):
 *  - rechaza extensiones peligrosas (.exe).
 *  - rechaza tamaño > LEX_DOCUMENT_MAX_MB (50MB por defecto).
 *  - rechaza mime fuera de la whitelist (config/lex.php).
 *  - rechaza mismatch entre extensión declarada y mime real (regla custom
 *    `MimeMatchesExtension`): un PDF con extensión `.txt` debe rechazarse.
 */
class DocumentMimeValidationTest extends TestCase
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

    private function actAsAdminAndCase(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin);

        return [$admin, $case];
    }

    public function test_rejects_exe_extension(): void
    {
        [, $case] = $this->actAsAdminAndCase();

        $exe = UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload');

        $this->post(route('documents.store', $case), [
            'file' => $exe,
            'title' => 'Malware',
            'document_type' => 'otro',
        ])->assertSessionHasErrors('file');
    }

    public function test_rejects_pdf_larger_than_max_mb(): void
    {
        [, $case] = $this->actAsAdminAndCase();

        // 60MB > 50MB por defecto en config/lex.php.
        $big = UploadedFile::fake()->create('grande.pdf', 60 * 1024, 'application/pdf');

        $this->post(route('documents.store', $case), [
            'file' => $big,
            'title' => 'PDF gigantesco',
            'document_type' => 'demanda',
        ])->assertSessionHasErrors('file');
    }

    public function test_rejects_mime_not_in_whitelist(): void
    {
        [, $case] = $this->actAsAdminAndCase();

        $flash = UploadedFile::fake()->create(
            'flash.swf',
            5,
            'application/x-shockwave-flash'
        );

        $this->post(route('documents.store', $case), [
            'file' => $flash,
            'title' => 'Flash',
            'document_type' => 'otro',
        ])->assertSessionHasErrors('file');
    }

    public function test_rejects_extension_mime_mismatch(): void
    {
        [, $case] = $this->actAsAdminAndCase();

        // Construimos un fichero con extensión .txt pero contenido PDF real.
        // El backend debe usar la regla custom `MimeMatchesExtension` para
        // detectar que el mime real (application/pdf) NO casa con .txt.
        $tmp = tempnam(sys_get_temp_dir(), 'lex_pdf_as_txt_');
        // Cabecera PDF mínima válida — suficiente para que finfo detecte PDF.
        file_put_contents($tmp, "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        $masquerade = new UploadedFile(
            $tmp,
            'demanda.txt',
            'application/pdf',
            null,
            true // test mode
        );

        $this->post(route('documents.store', $case), [
            'file' => $masquerade,
            'title' => 'Mismatch',
            'document_type' => 'otro',
        ])->assertSessionHasErrors('file');
    }
}
