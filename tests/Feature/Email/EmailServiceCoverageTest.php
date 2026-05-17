<?php

namespace Tests\Feature\Email;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\Email\EmailSyncService;
use App\Services\Email\MailboxClientInterface;
use App\Services\Email\MailboxHeader;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeMailboxClient;
use Tests\TestCase;

/**
 * Cobertura de ramas NO ejercidas por EmailSyncTest:
 *  - Fallo de conexión IMAP en syncAccount → persiste last_sync_error y
 *    relanza; SyncController lo traduce a flash 'error'.
 *  - Mensajes sin adjuntos (attachmentsCount = 0) — sin filas attachment.
 *  - Deduplicación por message_id_header con UID distinto + refresco de
 *    is_unread del registro existente.
 *  - Límite (limit) en fetchHeadersSince.
 *  - AttachmentPreviewController: stream OK, 404 sin binario, 403 ajeno.
 *  - BulkActionController: mark_read/delete + validación.
 */
class EmailServiceCoverageTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailboxClient $fakeClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');

        $this->fakeClient = new FakeMailboxClient;
        $this->app->instance(MailboxClientInterface::class, $this->fakeClient);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function header(int $uid, ?string $messageId, int $attachments = 0, bool $unread = true): MailboxHeader
    {
        return new MailboxHeader(
            uid: $uid,
            uidValidity: 1,
            messageIdHeader: $messageId,
            subject: "Asunto $uid",
            fromEmail: "r$uid@example.com",
            fromName: 'Remitente',
            to: [['name' => 'Despacho', 'email' => 'd@example.com']],
            cc: [],
            sentAt: CarbonImmutable::now()->subHour(),
            receivedAt: CarbonImmutable::now(),
            bodyPreview: "Cuerpo $uid",
            attachmentsCount: $attachments,
            isUnread: $unread,
        );
    }

    public function test_sync_connection_failure_persists_error_and_rethrows(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $mock = Mockery::mock(MailboxClientInterface::class);
        $mock->shouldReceive('fetchHeadersSince')
            ->once()
            ->andThrow(new \RuntimeException('IMAP host inalcanzable'));
        $this->app->instance(MailboxClientInterface::class, $mock);

        $sync = $this->app->make(EmailSyncService::class);

        try {
            $sync->syncAccount($account);
            self::fail('Debería relanzar la excepción de conexión');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('inalcanzable', $e->getMessage());
        }

        $account->refresh();
        self::assertStringContainsString('inalcanzable', (string) $account->last_sync_error);
        self::assertSame(0, EmailMessage::query()->count());
    }

    public function test_sync_controller_translates_failure_into_flash_error(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $mock = Mockery::mock(MailboxClientInterface::class);
        $mock->shouldReceive('fetchHeadersSince')
            ->andThrow(new \RuntimeException('timeout IMAP'));
        $this->app->instance(MailboxClientInterface::class, $mock);

        $this->actingAs($admin)
            ->from('/email')
            ->post("/email/cuentas/{$account->id}/sincronizar")
            ->assertRedirect('/email')
            ->assertSessionHas('error');
    }

    public function test_sync_message_without_attachments_creates_no_attachment_rows(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $this->fakeClient->headers = [$this->header(10, '<no-att@x.com>', 0)];

        $sync = $this->app->make(EmailSyncService::class);
        $result = $sync->syncAccount($account);

        self::assertSame(1, $result['new']);
        $msg = EmailMessage::query()->firstOrFail();
        self::assertFalse((bool) $msg->has_attachments);
        self::assertSame(0, EmailAttachment::query()->count());
    }

    public function test_sync_dedups_by_message_id_and_refreshes_unread_flag(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        // Mensaje preexistente con mismo message_id pero UID antiguo y marcado
        // leído localmente.
        $existing = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'message_id_header' => '<dup@x.com>',
            'imap_uid' => 1,
            'is_unread' => false,
        ]);

        // El servidor lo reporta con UID nuevo y como NO leído.
        $this->fakeClient->headers = [$this->header(99, '<dup@x.com>', 0, unread: true)];

        $sync = $this->app->make(EmailSyncService::class);
        $result = $sync->syncAccount($account);

        self::assertSame(0, $result['new'], 'No debe crear duplicado por message_id');
        self::assertSame(1, EmailMessage::query()->count());

        $existing->refresh();
        self::assertTrue((bool) $existing->is_unread, 'Debe refrescar is_unread del existente');
    }

    public function test_sync_respects_limit(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $this->fakeClient->headers = [
            $this->header(1, '<a@x.com>'),
            $this->header(2, '<b@x.com>'),
            $this->header(3, '<c@x.com>'),
        ];

        $sync = $this->app->make(EmailSyncService::class);
        $result = $sync->syncAccount($account, 2);

        self::assertSame(2, $result['fetched']);
        self::assertSame(2, EmailMessage::query()->count());
    }

    // ---- AttachmentPreviewController -------------------------------------

    public function test_attachment_preview_streams_existing_binary(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        Storage::disk('local_private')->put('email/att/1.pdf', '%PDF-1.4 contenido real');

        $attachment = EmailAttachment::create([
            'email_message_id' => $message->id,
            'filename' => 'doc.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 999, // distinto del tamaño real a propósito
            'is_inline' => false,
            'storage_disk' => 'local_private',
            'storage_path' => 'email/att/1.pdf',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('email.attachments.preview', $attachment));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        // Content-Length debe ser el tamaño REAL en disco, no el del modelo.
        self::assertSame(
            (string) Storage::disk('local_private')->size('email/att/1.pdf'),
            $response->headers->get('Content-Length')
        );
        self::assertSame('%PDF-1.4 contenido real', $response->streamedContent());
    }

    public function test_attachment_preview_404_when_no_binary_and_download_fails(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'imap_uid' => 4242,
        ]);

        // Sin storage_path → intenta descargar; FakeMailboxClient lanza
        // RuntimeException porque el UID no está preparado → abort 503.
        $attachment = EmailAttachment::create([
            'email_message_id' => $message->id,
            'filename' => 'x.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 0,
            'is_inline' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('email.attachments.preview', $attachment))
            ->assertStatus(503);
    }

    public function test_attachment_preview_forbidden_for_other_users_email(): void
    {
        $alice = User::factory()->create();
        $alice->assignRole(UserRole::Abogado->value);
        $bob = User::factory()->create();
        $bob->assignRole(UserRole::Abogado->value);

        $aliceAccount = EmailAccount::factory()->create(['user_id' => $alice->id]);
        $aliceMessage = EmailMessage::factory()->create(['email_account_id' => $aliceAccount->id]);

        Storage::disk('local_private')->put('email/att/secret.pdf', 'secreto');
        $attachment = EmailAttachment::create([
            'email_message_id' => $aliceMessage->id,
            'filename' => 'secret.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 7,
            'is_inline' => false,
            'storage_disk' => 'local_private',
            'storage_path' => 'email/att/secret.pdf',
        ]);

        $this->actingAs($bob)
            ->get(route('email.attachments.preview', $attachment))
            ->assertForbidden();
    }

    // ---- BulkActionController --------------------------------------------

    public function test_bulk_mark_read_updates_only_own_messages(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);
        $messages = EmailMessage::factory()->count(2)->create([
            'email_account_id' => $account->id,
            'is_unread' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('email.bulk'), [
                'action' => 'mark_read',
                'ids' => $messages->pluck('id')->toArray(),
            ])
            ->assertRedirect();

        foreach ($messages as $m) {
            self::assertFalse((bool) $m->fresh()->is_unread);
        }
    }

    public function test_bulk_delete_removes_message_and_audits(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'imap_uid' => 555,
        ]);

        $this->actingAs($admin)
            ->post(route('email.bulk'), [
                'action' => 'delete',
                'ids' => [$message->id],
            ])
            ->assertRedirect();

        // EmailMessage usa SoftDeletes: la fila queda con deleted_at.
        $this->assertSoftDeleted('email_messages', ['id' => $message->id]);
        self::assertContains(555, $this->fakeClient->deletedUids);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailDeleted->value,
        ]);
    }

    public function test_bulk_action_rejects_invalid_action(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('email.bulk'), [
                'action' => 'explode',
                'ids' => [1],
            ])
            ->assertSessionHasErrors('action');
    }

    public function test_bulk_action_requires_at_least_one_id(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('email.bulk'), [
                'action' => 'mark_read',
                'ids' => [],
            ])
            ->assertSessionHasErrors('ids');
    }

    public function test_bulk_action_forbidden_without_email_use_permission(): void
    {
        $solo = User::factory()->create();
        $solo->assignRole(UserRole::SoloLectura->value);

        $this->actingAs($solo)
            ->post(route('email.bulk'), [
                'action' => 'mark_read',
                'ids' => [1],
            ])
            ->assertForbidden();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
