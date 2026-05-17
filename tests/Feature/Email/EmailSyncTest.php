<?php

namespace Tests\Feature\Email;

use App\Enums\AuditAction;
use App\Enums\EmailMessageStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Email\EmailSyncService;
use App\Services\Email\MailboxAttachment;
use App\Services\Email\MailboxClientInterface;
use App\Services\Email\MailboxHeader;
use App\Services\Email\MailboxMessageDetails;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeMailboxClient;
use Tests\TestCase;

/**
 * Cobertura del módulo Email IMAP (cuentas + sync + vinculación) sin
 * tocar IMAP real: el MailboxClientInterface se sustituye por
 * FakeMailboxClient.
 */
class EmailSyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailboxClient $fakeClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');

        $this->fakeClient = new FakeMailboxClient();
        $this->app->instance(MailboxClientInterface::class, $this->fakeClient);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function makeHeader(int $uid, string $messageId, ?string $subject = null): MailboxHeader
    {
        return new MailboxHeader(
            uid: $uid,
            uidValidity: 1,
            messageIdHeader: $messageId,
            subject: $subject ?? "Asunto $uid",
            fromEmail: "remitente$uid@example.com",
            fromName: 'Remitente Test',
            to: [['name' => 'Despacho', 'email' => 'despacho@example.com']],
            cc: [],
            sentAt: CarbonImmutable::now()->subHour(),
            receivedAt: CarbonImmutable::now(),
            bodyPreview: "Cuerpo del email $uid",
            attachmentsCount: 0,
        );
    }

    public function test_sync_creates_email_messages_from_headers(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $this->fakeClient->headers = [
            $this->makeHeader(101, '<id-1@x.com>'),
            $this->makeHeader(102, '<id-2@x.com>'),
            $this->makeHeader(103, '<id-3@x.com>'),
        ];

        $sync = $this->app->make(EmailSyncService::class);
        $result = $sync->syncAccount($account);

        $this->assertSame(3, $result['fetched']);
        $this->assertSame(3, $result['new']);

        $account->refresh();
        $this->assertSame(103, $account->last_synced_uid);
        $this->assertNotNull($account->last_synced_at);

        $this->assertSame(3, EmailMessage::query()->count());

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailSynced->value,
        ]);
    }

    public function test_sync_is_idempotent_on_repeated_runs(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        $this->fakeClient->headers = [
            $this->makeHeader(10, '<id-x@x.com>'),
        ];

        $sync = $this->app->make(EmailSyncService::class);
        $sync->syncAccount($account);
        $second = $sync->syncAccount($account);

        $this->assertSame(0, $second['new']);
        $this->assertSame(1, EmailMessage::query()->count());
    }

    public function test_link_creates_communication_and_promotes_attachments(): void
    {
        $admin = $this->adminUser();
        $account = EmailAccount::factory()->create(['user_id' => $admin->id]);

        // Sync trae UN email con 2 adjuntos (placeholders).
        $this->fakeClient->headers = [
            new MailboxHeader(
                uid: 50,
                uidValidity: 1,
                messageIdHeader: '<msg@x.com>',
                subject: 'Demanda contestación',
                fromEmail: 'cliente@example.com',
                fromName: 'Cliente Importante',
                to: [['name' => null, 'email' => 'despacho@example.com']],
                cc: [],
                sentAt: CarbonImmutable::now()->subHour(),
                receivedAt: CarbonImmutable::now(),
                bodyPreview: 'Adjunto la documentación solicitada',
                attachmentsCount: 2,
            ),
        ];
        $this->fakeClient->detailsByUid[50] = new MailboxMessageDetails(
            bodyText: 'Adjunto la documentación solicitada para la demanda.',
            bodyHtml: null,
            attachments: [
                new MailboxAttachment(
                    filename: 'demanda.pdf',
                    mimeType: 'application/pdf',
                    sizeBytes: 1024,
                    contentId: null,
                    isInline: false,
                    content: '%PDF-1.4 fake demanda',
                ),
                new MailboxAttachment(
                    filename: 'anexo.pdf',
                    mimeType: 'application/pdf',
                    sizeBytes: 512,
                    contentId: null,
                    isInline: false,
                    content: '%PDF-1.4 fake anexo',
                ),
            ],
        );

        $sync = $this->app->make(EmailSyncService::class);
        $sync->syncAccount($account);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $message = EmailMessage::query()->firstOrFail();

        $this->actingAs($admin)
            ->post("/email/{$message->id}/vincular", [
                'case_id' => $case->id,
                'promote_attachments' => true,
            ])
            ->assertRedirect("/email/{$message->id}");

        $message->refresh();
        $this->assertSame(EmailMessageStatus::Vinculado, $message->status);
        $this->assertSame($case->id, $message->case_id);
        $this->assertNotNull($message->communication_id);

        // 2 adjuntos descargados con storage_path.
        $attachments = $message->attachments()->get();
        $this->assertCount(2, $attachments);
        $this->assertNotNull($attachments[0]->storage_path);
        $this->assertNotNull($attachments[0]->document_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailLinkedToCase->value,
        ]);
    }

    public function test_user_cannot_see_emails_from_other_users(): void
    {
        $alice = User::factory()->create();
        $alice->assignRole(UserRole::Abogado->value);

        $bob = User::factory()->create();
        $bob->assignRole(UserRole::Abogado->value);

        $aliceAccount = EmailAccount::factory()->create(['user_id' => $alice->id]);
        $aliceMessage = EmailMessage::factory()->create([
            'email_account_id' => $aliceAccount->id,
        ]);

        $this->actingAs($bob)
            ->get("/email/{$aliceMessage->id}")
            ->assertForbidden();
    }

    public function test_user_cannot_sync_account_owned_by_another_user(): void
    {
        $alice = User::factory()->create();
        $alice->assignRole(UserRole::Abogado->value);

        $bob = User::factory()->create();
        $bob->assignRole(UserRole::Abogado->value);

        $aliceAccount = EmailAccount::factory()->create(['user_id' => $alice->id]);

        $this->actingAs($bob)
            ->post("/email/cuentas/{$aliceAccount->id}/sincronizar")
            ->assertForbidden();
    }

    public function test_password_is_encrypted_at_rest(): void
    {
        $admin = $this->adminUser();

        $account = new EmailAccount([
            'user_id' => $admin->id,
            'label' => 'Test',
            'email' => 'test@example.com',
            'imap_host' => 'imap.test.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'test@example.com',
            'is_active' => true,
        ]);
        $account->setImapPassword('SuperSecreto2026!');
        $account->save();

        $raw = \DB::table('email_accounts')
            ->where('id', $account->id)
            ->value('imap_password_encrypted');

        $this->assertIsString($raw);
        $this->assertStringNotContainsString('SuperSecreto2026!', $raw);

        $this->assertSame('SuperSecreto2026!', $account->fresh()->readDecryptedImapPassword());
    }

    public function test_index_lists_only_own_messages(): void
    {
        $alice = User::factory()->create();
        $alice->assignRole(UserRole::Abogado->value);

        $bob = User::factory()->create();
        $bob->assignRole(UserRole::Abogado->value);

        $aliceAccount = EmailAccount::factory()->create(['user_id' => $alice->id]);
        $bobAccount = EmailAccount::factory()->create(['user_id' => $bob->id]);

        EmailMessage::factory()->count(3)->create([
            'email_account_id' => $aliceAccount->id,
        ]);
        EmailMessage::factory()->count(2)->create([
            'email_account_id' => $bobAccount->id,
        ]);

        $this->actingAs($alice)
            ->get('/email')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('email/index')
                ->has('messages.data', 3)
            );
    }
}
