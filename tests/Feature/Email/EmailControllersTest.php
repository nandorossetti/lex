<?php

namespace Tests\Feature\Email;

use App\Enums\AuditAction;
use App\Enums\EmailMessageStatus;
use App\Enums\UserRole;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\Email\MailboxClientInterface;
use App\Services\Email\MailboxMessageDetails;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeMailboxClient;
use Tests\TestCase;

/**
 * Cobertura de los controladores HTTP del módulo Email que NO ejercita
 * EmailSyncTest: Index, Show, Ignore, BulkAction, Attachment
 * download/preview. Éxito + autorización denegada + validación + auditoría.
 */
class EmailControllersTest extends TestCase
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

    private function abogado(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);

        return $user;
    }

    private function contabilidad(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Contabilidad->value);

        return $user;
    }

    private function attachmentOnDisk(EmailMessage $message): EmailAttachment
    {
        Storage::disk('local_private')->put('email/att-1.pdf', '%PDF-1.4 contenido');

        return EmailAttachment::create([
            'email_message_id' => $message->id,
            'filename' => 'contrato.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 18,
            'is_inline' => false,
            'storage_disk' => 'local_private',
            'storage_path' => 'email/att-1.pdf',
            'checksum' => hash('sha256', 'x'),
        ]);
    }

    // ---- IndexController ----

    public function test_index_requires_email_use_permission(): void
    {
        $this->actingAs($this->contabilidad())
            ->get('/email')
            ->assertForbidden();
    }

    public function test_index_filters_by_account_status_and_search(): void
    {
        $user = $this->abogado();
        $accA = EmailAccount::factory()->create(['user_id' => $user->id, 'label' => 'A']);
        $accB = EmailAccount::factory()->create(['user_id' => $user->id, 'label' => 'B']);

        EmailMessage::factory()->create([
            'email_account_id' => $accA->id,
            'subject' => 'Demanda urgente',
            'status' => EmailMessageStatus::Pendiente->value,
        ]);
        EmailMessage::factory()->create([
            'email_account_id' => $accA->id,
            'subject' => 'Otro asunto',
            'status' => EmailMessageStatus::Ignorado->value,
        ]);
        EmailMessage::factory()->create([
            'email_account_id' => $accB->id,
            'subject' => 'Demanda en cuenta B',
            'status' => EmailMessageStatus::Pendiente->value,
        ]);

        // Filtro por cuenta + búsqueda.
        $this->actingAs($user)
            ->get('/email?account_id='.$accA->id.'&q=demanda')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('email/index')
                ->has('messages.data', 1)
            );

        // Filtro por estado.
        $this->actingAs($user)
            ->get('/email?status='.EmailMessageStatus::Ignorado->value)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('messages.data', 1));
    }

    // ---- ShowController ----

    public function test_show_marks_message_read_and_loads_body(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'is_unread' => true,
            'imap_uid' => 4321,
        ]);

        $this->fakeClient->detailsByUid[4321] = new MailboxMessageDetails(
            bodyText: 'Cuerpo de prueba',
            bodyHtml: '<p>Cuerpo de prueba</p>',
            attachments: [],
        );

        $this->actingAs($user)
            ->get("/email/{$message->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('email/show')
                ->where('body.text', 'Cuerpo de prueba')
            );

        $this->assertFalse($message->fresh()->is_unread);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailMarkedRead->value,
        ]);
    }

    public function test_show_tolerates_imap_failure(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'is_unread' => false,
            'imap_uid' => 9999, // sin detalles preparados -> RuntimeException interno
        ]);

        $this->actingAs($user)
            ->get("/email/{$message->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('email/show')
                ->where('body.error', fn ($v) => is_string($v) && $v !== '')
            );
    }

    public function test_show_forbidden_for_non_owner(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        $this->actingAs($intruder)
            ->get("/email/{$message->id}")
            ->assertForbidden();
    }

    // ---- IgnoreController ----

    public function test_ignore_sets_status_and_audits(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'status' => EmailMessageStatus::Pendiente->value,
        ]);

        $this->actingAs($user)
            ->post("/email/{$message->id}/ignorar")
            ->assertRedirect();

        $this->assertSame(EmailMessageStatus::Ignorado, $message->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailIgnored->value,
        ]);
    }

    public function test_ignore_forbidden_for_non_owner(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        $this->actingAs($intruder)
            ->post("/email/{$message->id}/ignorar")
            ->assertForbidden();
    }

    // ---- BulkActionController ----

    public function test_bulk_validation_rejects_unknown_action(): void
    {
        $user = $this->abogado();

        $this->actingAs($user)
            ->from('/email')
            ->post('/email/acciones', ['action' => 'explode', 'ids' => [1]])
            ->assertSessionHasErrors('action');
    }

    public function test_bulk_validation_requires_ids(): void
    {
        $this->actingAs($this->abogado())
            ->from('/email')
            ->post('/email/acciones', ['action' => 'mark_read', 'ids' => []])
            ->assertSessionHasErrors('ids');
    }

    public function test_bulk_mark_read_only_affects_own_messages(): void
    {
        $user = $this->abogado();
        $other = $this->abogado();

        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $otherAccount = EmailAccount::factory()->create(['user_id' => $other->id]);

        $mine = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'is_unread' => true,
            'imap_uid' => 11,
        ]);
        $foreign = EmailMessage::factory()->create([
            'email_account_id' => $otherAccount->id,
            'is_unread' => true,
            'imap_uid' => 22,
        ]);

        $this->actingAs($user)
            ->post('/email/acciones', [
                'action' => 'mark_read',
                'ids' => [$mine->id, $foreign->id],
            ])
            ->assertRedirect();

        $this->assertFalse($mine->fresh()->is_unread);
        // El mensaje ajeno se filtra por whereHas account.user_id.
        $this->assertTrue($foreign->fresh()->is_unread);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailMarkedRead->value,
        ]);
    }

    public function test_bulk_delete_removes_message_and_audits(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create([
            'email_account_id' => $account->id,
            'imap_uid' => 77,
        ]);

        $this->actingAs($user)
            ->post('/email/acciones', [
                'action' => 'delete',
                'ids' => [$message->id],
            ])
            ->assertRedirect();

        // EmailMessage usa SoftDeletes: la fila permanece con deleted_at.
        $this->assertSoftDeleted('email_messages', ['id' => $message->id]);
        $this->assertContains(77, $this->fakeClient->deletedUids);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailDeleted->value,
        ]);
    }

    public function test_bulk_requires_email_use_permission(): void
    {
        $this->actingAs($this->contabilidad())
            ->post('/email/acciones', ['action' => 'mark_read', 'ids' => [1]])
            ->assertForbidden();
    }

    // ---- AttachmentDownloadController ----

    public function test_attachment_download_succeeds_and_audits(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);
        $attachment = $this->attachmentOnDisk($message);

        $this->actingAs($user)
            ->get("/email/adjuntos/{$attachment->id}/descargar")
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=contrato.pdf');

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAttachmentDownloaded->value,
        ]);
    }

    public function test_attachment_download_404_when_binary_missing(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);
        $attachment = EmailAttachment::create([
            'email_message_id' => $message->id,
            'filename' => 'sin-binario.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 0,
            'is_inline' => false,
        ]);

        $this->actingAs($user)
            ->get("/email/adjuntos/{$attachment->id}/descargar")
            ->assertNotFound();
    }

    public function test_attachment_download_forbidden_for_non_owner(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);
        $attachment = $this->attachmentOnDisk($message);

        $this->actingAs($intruder)
            ->get("/email/adjuntos/{$attachment->id}/descargar")
            ->assertForbidden();
    }

    // ---- AttachmentPreviewController ----

    public function test_attachment_preview_streams_inline(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);
        $attachment = $this->attachmentOnDisk($message);

        $response = $this->actingAs($user)
            ->get("/email/adjuntos/{$attachment->id}/preview");

        $response->assertOk();
        $this->assertStringContainsString('inline;', (string) $response->headers->get('content-disposition'));
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertSame('nosniff', $response->headers->get('x-content-type-options'));
    }

    public function test_attachment_preview_forbidden_for_non_owner(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);
        $attachment = $this->attachmentOnDisk($message);

        $this->actingAs($intruder)
            ->get("/email/adjuntos/{$attachment->id}/preview")
            ->assertForbidden();
    }

    public function test_link_validation_rejects_missing_case(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $message = EmailMessage::factory()->create(['email_account_id' => $account->id]);

        $this->actingAs($user)
            ->from("/email/{$message->id}")
            ->post("/email/{$message->id}/vincular", ['case_id' => 999999])
            ->assertSessionHasErrors('case_id');
    }
}
