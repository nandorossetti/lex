<?php

namespace Tests\Feature\Lexnet;

use App\Enums\AuditAction;
use App\Enums\LexnetFileKind;
use App\Enums\LexnetNotificationStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use App\Models\LexnetNotificationFile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de los controladores HTTP LexNET que NO ejercita
 * LexnetImportTest: Index (permisos), Show, DownloadFile, Archive,
 * Store (validación), más autorización denegada en Acknowledge / Link /
 * Destroy. Éxito + autorización denegada + validación + auditoría.
 */
class LexnetControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function abogado(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);

        return $user;
    }

    private function soloLectura(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::SoloLectura->value);

        return $user;
    }

    private function noLexnet(): User
    {
        // Contabilidad no tiene ningún permiso lexnet.*
        $user = User::factory()->create();
        $user->assignRole(UserRole::Contabilidad->value);

        return $user;
    }

    private function fileFor(LexnetNotification $n, array $overrides = []): LexnetNotificationFile
    {
        Storage::disk('local_private')->put('lexnet/file.pdf', '%PDF-1.4 lexnet doc');

        return LexnetNotificationFile::create(array_merge([
            'lexnet_notification_id' => $n->id,
            'kind' => LexnetFileKind::Escrito->value,
            'original_filename' => 'escrito.pdf',
            'storage_disk' => 'local_private',
            'storage_path' => 'lexnet/file.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 19,
            'checksum' => hash('sha256', 'doc'),
        ], $overrides));
    }

    // ---- IndexController ----

    public function test_index_requires_lexnet_view_permission(): void
    {
        $this->actingAs($this->noLexnet())
            ->get('/lexnet')
            ->assertForbidden();
    }

    public function test_index_solo_lectura_can_list(): void
    {
        LexnetNotification::factory()->count(2)->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        $this->actingAs($this->soloLectura())
            ->get('/lexnet')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('lexnet/index')
                ->has('notifications.data', 2)
            );
    }

    public function test_index_filters_by_status_and_search(): void
    {
        $admin = $this->admin();
        LexnetNotification::factory()->create([
            'uploaded_by' => $admin->id,
            'subject' => 'Notificacion buscable',
            'status' => LexnetNotificationStatus::Pendiente->value,
        ]);
        LexnetNotification::factory()->create([
            'uploaded_by' => $admin->id,
            'subject' => 'Otra cosa',
            'status' => LexnetNotificationStatus::Archivada->value,
        ]);

        $this->actingAs($admin)
            ->get('/lexnet?q=buscable')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('notifications.data', 1));

        $this->actingAs($admin)
            ->get('/lexnet?status='.LexnetNotificationStatus::Archivada->value)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('notifications.data', 1));
    }

    // ---- ShowController ----

    public function test_show_renders_for_authorised_user(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        $this->actingAs($this->soloLectura())
            ->get("/lexnet/{$notification->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('lexnet/show')
                ->where('notification.id', $notification->id)
            );
    }

    public function test_show_forbidden_without_lexnet_view(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        $this->actingAs($this->noLexnet())
            ->get("/lexnet/{$notification->id}")
            ->assertForbidden();
    }

    // ---- DownloadFileController ----

    public function test_download_file_succeeds_and_audits(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create(['uploaded_by' => $admin->id]);
        $file = $this->fileFor($notification);

        $this->actingAs($admin)
            ->get("/lexnet/archivos/{$file->id}/descargar")
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=escrito.pdf');

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetFileDownloaded->value,
        ]);
    }

    public function test_download_file_404_when_binary_missing(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create(['uploaded_by' => $admin->id]);
        $file = $this->fileFor($notification, ['storage_path' => 'lexnet/no-existe.pdf']);

        $this->actingAs($admin)
            ->get("/lexnet/archivos/{$file->id}/descargar")
            ->assertNotFound();
    }

    public function test_download_file_forbidden_without_view(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create(['uploaded_by' => $admin->id]);
        $file = $this->fileFor($notification);

        $this->actingAs($this->noLexnet())
            ->get("/lexnet/archivos/{$file->id}/descargar")
            ->assertForbidden();
    }

    // ---- ArchiveController ----

    public function test_archive_sets_status_and_audits(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $admin->id,
            'status' => LexnetNotificationStatus::Pendiente->value,
        ]);

        $this->actingAs($admin)
            ->post("/lexnet/{$notification->id}/archivar")
            ->assertRedirect();

        $this->assertSame(LexnetNotificationStatus::Archivada, $notification->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetArchived->value,
        ]);
    }

    public function test_archive_forbidden_without_acknowledge_permission(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        // SoloLectura tiene lexnet.view pero NO lexnet.acknowledge.
        $this->actingAs($this->soloLectura())
            ->post("/lexnet/{$notification->id}/archivar")
            ->assertForbidden();
    }

    // ---- AcknowledgeController (autorización) ----

    public function test_acknowledge_forbidden_without_permission(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        $this->actingAs($this->soloLectura())
            ->post("/lexnet/{$notification->id}/acuse")
            ->assertForbidden();
    }

    public function test_acknowledge_is_noop_when_already_acknowledged(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->acknowledged()->create([
            'uploaded_by' => $admin->id,
        ]);
        $previousAck = $notification->acknowledged_at;

        $this->actingAs($admin)
            ->post("/lexnet/{$notification->id}/acuse")
            ->assertRedirect();

        $notification->refresh();
        $this->assertSame(LexnetNotificationStatus::AcuseRecibido, $notification->status);
        // No re-escribe acknowledged_at ni emite un segundo audit log.
        $this->assertEquals($previousAck->timestamp, $notification->acknowledged_at->timestamp);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => AuditAction::LexnetAcknowledged->value,
            'entity_id' => (string) $notification->id,
        ]);
    }

    // ---- LinkToCaseController (validación + autorización) ----

    public function test_link_validation_rejects_missing_case(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create(['uploaded_by' => $admin->id]);

        $this->actingAs($admin)
            ->from("/lexnet/{$notification->id}")
            ->post("/lexnet/{$notification->id}/vincular", ['case_id' => 999999])
            ->assertSessionHasErrors('case_id');
    }

    public function test_link_forbidden_without_link_permission(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        // SoloLectura no tiene lexnet.link.
        $this->actingAs($this->soloLectura())
            ->post("/lexnet/{$notification->id}/vincular", ['case_id' => $case->id])
            ->assertForbidden();
    }

    public function test_link_without_promote_keeps_files_unpromoted(): void
    {
        $admin = $this->admin();
        $notification = LexnetNotification::factory()->create(['uploaded_by' => $admin->id]);
        $file = $this->fileFor($notification, ['size_bytes' => 4096]);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post("/lexnet/{$notification->id}/vincular", [
                'case_id' => $case->id,
                'promote_files' => false,
            ])
            ->assertRedirect("/lexnet/{$notification->id}");

        $notification->refresh();
        $this->assertSame($case->id, $notification->case_id);
        $this->assertSame(LexnetNotificationStatus::Vinculada, $notification->status);
        $this->assertNull($file->fresh()->document_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::LexnetLinkedToCase->value,
        ]);
    }

    // ---- DestroyController (autorización fina) ----

    public function test_destroy_forbidden_for_abogado_without_delete_permission(): void
    {
        $notification = LexnetNotification::factory()->create([
            'uploaded_by' => $this->admin()->id,
        ]);

        // Abogado no tiene lexnet.delete.
        $this->actingAs($this->abogado())
            ->delete("/lexnet/{$notification->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('lexnet_notifications', ['id' => $notification->id]);
    }

    // ---- StoreController (validación) ----

    public function test_store_validation_rejects_non_zip(): void
    {
        $admin = $this->admin();
        $bad = UploadedFile::fake()->create('document.txt', 10, 'text/plain');

        $this->actingAs($admin)
            ->from('/lexnet')
            ->post('/lexnet', ['package' => $bad])
            ->assertSessionHasErrors('package');
    }

    public function test_store_validation_requires_package(): void
    {
        $this->actingAs($this->admin())
            ->from('/lexnet')
            ->post('/lexnet', [])
            ->assertSessionHasErrors('package');
    }
}
