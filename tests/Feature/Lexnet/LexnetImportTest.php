<?php

namespace Tests\Feature\Lexnet;

use App\Enums\AuditAction;
use App\Enums\LexnetFileKind;
use App\Enums\LexnetMessageClass;
use App\Enums\LexnetNotificationStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use App\Models\User;
use App\Services\Lexnet\LexnetZipImporter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use ZipArchive;

/**
 * Cobertura del flujo LexNET extremo a extremo:
 *
 *  - Subida de un ZIP construido con el descriptor real anonimizado.
 *  - Persistencia de notificación + archivos + auditoría.
 *  - Idempotencia: el mismo ZIP no se duplica.
 *  - Vinculación a expediente con promoción de archivos al gestor
 *    documental.
 *  - Permisos: roles sin `lexnet.upload`/`lexnet.link` reciben 403.
 */
class LexnetImportTest extends TestCase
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

    /**
     * Construye un ZIP en memoria con el descriptor del fixture y dos
     * PDFs sintéticos (acuse + diligencia) para que el classifier asigne
     * `escrito` y `acuse`.
     */
    private function buildZip(string $name = 'mensaje_LEXNET_202605_001234.zip'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lex_zip_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE);

        $fixture = file_get_contents(base_path('tests/Fixtures/lexnet/DescriptorMensaje.xml'));
        $zip->addFromString('DescriptorMensaje.xml', $fixture);
        // PDF mínimo válido (no se renderiza, solo lo necesitamos para que
        // pase mime + checksum y se persista la fila).
        // PDFs sintéticos con relleno >= 1024 bytes para superar el
        // umbral del LinkToCaseController que descarta firmas y
        // resguardos pequeños (~176 B).
        $minimalPdf = "%PDF-1.4\n%test\n".str_repeat('x', 1200);
        $zip->addFromString('Acuse.pdf', $minimalPdf);
        $zip->addFromString('Diligencia.pdf', $minimalPdf.'diligencia');
        $zip->addFromString('Anexo_001.pdf', $minimalPdf.'anexo');

        $zip->close();

        return new UploadedFile($tmp, $name, 'application/zip', null, true);
    }

    public function test_admin_imports_zip_creates_notification_and_files(): void
    {
        $admin = $this->adminUser();

        $upload = $this->buildZip();
        $importer = app(LexnetZipImporter::class);

        $result = $importer->importUpload($upload, $admin);

        $this->assertTrue($result['created']);

        /** @var LexnetNotification $notification */
        $notification = $result['notification']->fresh();

        $this->assertSame('LEXNET-202605-001234', $notification->external_id);
        $this->assertSame(LexnetMessageClass::Notificacion, $notification->message_class);
        $this->assertSame(LexnetNotificationStatus::Pendiente, $notification->status);
        $this->assertSame('JUZGADO DE LO MERCANTIL Nº 1 DE MADRID', $notification->court_name);
        $this->assertSame('145/2026', $notification->procedure_number);
        $this->assertSame('28079421C20260000123', $notification->nig);
        $this->assertSame('civil', $notification->jurisdiction);

        $files = $notification->files()->get();
        $this->assertCount(4, $files);

        $kinds = $files->pluck('kind')->map(fn ($k) => $k->value)->toArray();
        $this->assertContains(LexnetFileKind::Descriptor->value, $kinds);
        $this->assertContains(LexnetFileKind::Escrito->value, $kinds);
        $this->assertContains(LexnetFileKind::Acuse->value, $kinds);
        $this->assertContains(LexnetFileKind::Anexo->value, $kinds);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetUploaded->value,
            'entity_type' => LexnetNotification::class,
            'entity_id' => (string) $notification->id,
        ]);
    }

    public function test_reuploading_same_zip_is_idempotent(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $first = $importer->importUpload($this->buildZip(), $admin);
        $this->assertTrue($first['created']);

        // Segundo intento — mismo contenido, distinto fichero temporal.
        $second = $importer->importUpload($this->buildZip(), $admin);
        $this->assertFalse($second['created']);
        $this->assertSame($first['notification']->id, $second['notification']->id);

        $this->assertSame(1, LexnetNotification::query()->count());
    }

    public function test_invalid_zip_returns_runtime_exception(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $tmp = tempnam(sys_get_temp_dir(), 'lex_bad_');
        file_put_contents($tmp, 'esto-no-es-un-zip');
        $bad = new UploadedFile($tmp, 'fake.zip', 'application/zip', null, true);

        $this->expectException(\RuntimeException::class);
        $importer->importUpload($bad, $admin);
    }

    public function test_zip_without_descriptor_xml_is_accepted_with_fallback(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $tmp = tempnam(sys_get_temp_dir(), 'lex_nodesc_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE);
        $zip->addFromString('Anexo.pdf', '%PDF-1.4 fake anexo');
        $zip->close();

        $upload = new UploadedFile($tmp, 'paquete-sin-descriptor.zip', 'application/zip', null, true);

        $result = $importer->importUpload($upload, $admin);

        $this->assertTrue($result['created']);
        $notification = $result['notification']->fresh();

        // Sin descriptor → message_class cae a "otros" y los demás
        // metadatos quedan null; el subject toma el nombre del ZIP
        // como pista.
        $this->assertSame(\App\Enums\LexnetMessageClass::Otros, $notification->message_class);
        $this->assertSame('paquete-sin-descriptor', $notification->subject);
        $this->assertNull($notification->procedure_number);

        // Los archivos sí se persisten para que el usuario pueda
        // descargarlos / vincularlos.
        $this->assertSame(1, $notification->files()->count());
    }

    public function test_link_to_case_promotes_files_to_documents(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $result = $importer->importUpload($this->buildZip(), $admin);
        $notification = $result['notification'];

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post("/lexnet/{$notification->id}/vincular", [
                'case_id' => $case->id,
                'promote_files' => true,
            ])
            ->assertRedirect("/lexnet/{$notification->id}");

        $notification->refresh();
        $this->assertSame($case->id, $notification->case_id);
        $this->assertSame(LexnetNotificationStatus::Vinculada, $notification->status);

        // Promovió escrito + acuse + anexos (3 documentos), no el descriptor.
        $promoted = $notification->files()
            ->whereNotNull('document_id')
            ->get();
        $this->assertCount(3, $promoted);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetLinkedToCase->value,
            'entity_id' => (string) $notification->id,
        ]);
    }

    public function test_user_without_upload_permission_cannot_post_zip(): void
    {
        $solo = User::factory()->create();
        $solo->assignRole(UserRole::SoloLectura->value);

        $upload = $this->buildZip();

        $this->actingAs($solo)
            ->post('/lexnet', ['package' => $upload])
            ->assertForbidden();
    }

    public function test_acknowledge_marks_status_and_audits(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $result = $importer->importUpload($this->buildZip(), $admin);
        $notification = $result['notification'];

        $this->actingAs($admin)
            ->post("/lexnet/{$notification->id}/acuse")
            ->assertRedirect();

        $notification->refresh();
        $this->assertSame(LexnetNotificationStatus::AcuseRecibido, $notification->status);
        $this->assertNotNull($notification->acknowledged_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetAcknowledged->value,
            'entity_id' => (string) $notification->id,
        ]);
    }

    public function test_admin_can_delete_notification(): void
    {
        $admin = $this->adminUser();
        $importer = app(LexnetZipImporter::class);

        $result = $importer->importUpload($this->buildZip(), $admin);
        $notification = $result['notification'];

        $this->actingAs($admin)
            ->delete("/lexnet/{$notification->id}")
            ->assertRedirect('/lexnet');

        $this->assertSoftDeleted('lexnet_notifications', ['id' => $notification->id]);
    }

    public function test_index_lists_notifications_for_authorised_users(): void
    {
        $admin = $this->adminUser();
        LexnetNotification::factory()->count(3)->create([
            'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/lexnet')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('lexnet/index')
                ->has('notifications.data', 3)
            );
    }
}
