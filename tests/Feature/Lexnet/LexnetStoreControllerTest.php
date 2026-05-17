<?php

namespace Tests\Feature\Lexnet;

use App\Enums\UserRole;
use App\Models\LexnetNotification;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use ZipArchive;

/**
 * Cobertura específica de App\Http\Controllers\Lexnet\StoreController
 * (POST /lexnet) vía HTTP, no del importer directo:
 *  - Subida válida → redirect a lexnet.show con flash de éxito.
 *  - Re-subida idempotente → redirect a la notificación existente con
 *    el otro mensaje flash ('ya estaba importado').
 *  - ZIP corrupto → RuntimeException capturada → back()->withErrors.
 *  - Validación de ImportZipRequest: sin fichero / no-zip.
 *  - Autorización: sin permiso lexnet.upload → 403.
 */
class LexnetStoreControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function buildZip(string $name = 'mensaje_LEXNET_202605_001234.zip'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lex_sc_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE);

        $fixture = file_get_contents(base_path('tests/Fixtures/lexnet/DescriptorMensaje.xml'));
        $zip->addFromString('DescriptorMensaje.xml', $fixture);
        $minimalPdf = "%PDF-1.4\n%test\n".str_repeat('x', 1200);
        $zip->addFromString('Acuse.pdf', $minimalPdf);
        $zip->addFromString('Diligencia.pdf', $minimalPdf.'diligencia');
        $zip->close();

        return new UploadedFile($tmp, $name, 'application/zip', null, true);
    }

    public function test_post_zip_imports_and_redirects_to_show_with_success_flash(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)
            ->post(route('lexnet.store'), ['package' => $this->buildZip()]);

        $notification = LexnetNotification::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('lexnet.show', $notification));
        $response->assertSessionHas('status', 'Notificación importada correctamente.');
    }

    public function test_reposting_same_zip_redirects_to_existing_with_idempotent_flash(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('lexnet.store'), ['package' => $this->buildZip()])
            ->assertRedirect();

        $existing = LexnetNotification::query()->firstOrFail();

        $response = $this->actingAs($admin)
            ->post(route('lexnet.store'), ['package' => $this->buildZip()]);

        $response->assertRedirect(route('lexnet.show', $existing));
        $response->assertSessionHas(
            'status',
            'El paquete ya estaba importado: te llevamos a la notificación existente.'
        );

        self::assertSame(1, LexnetNotification::query()->count());
    }

    public function test_corrupt_zip_returns_back_with_package_error(): void
    {
        $admin = $this->adminUser();

        $tmp = tempnam(sys_get_temp_dir(), 'lex_bad_');
        file_put_contents($tmp, 'esto-no-es-un-zip-real');
        // Extensión/MIME válidos para superar ImportZipRequest; el importer
        // lanza RuntimeException al no poder abrir el ZIP.
        $bad = new UploadedFile($tmp, 'paquete.zip', 'application/zip', null, true);

        $this->actingAs($admin)
            ->from(route('lexnet.index'))
            ->post(route('lexnet.store'), ['package' => $bad])
            ->assertRedirect(route('lexnet.index'))
            ->assertSessionHasErrors('package');

        self::assertSame(0, LexnetNotification::query()->count());
    }

    public function test_missing_file_fails_validation(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('lexnet.store'), [])
            ->assertSessionHasErrors('package');
    }

    public function test_non_zip_file_fails_validation(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('lexnet.store'), [
                'package' => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('package');
    }

    public function test_user_without_upload_permission_gets_403(): void
    {
        $solo = User::factory()->create();
        $solo->assignRole(UserRole::SoloLectura->value);

        $this->actingAs($solo)
            ->post(route('lexnet.store'), ['package' => $this->buildZip()])
            ->assertForbidden();
    }
}
