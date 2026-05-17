<?php

namespace Tests\Feature\Email;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Email\MailboxClientInterface;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeMailboxClient;
use Tests\TestCase;

/**
 * Cobertura de los controladores de cuentas IMAP: Index, Store, Update,
 * Destroy y TestConnection. Cubre éxito, validación, autorización
 * denegada (sin permiso y cuenta ajena) y auditoría. Conexión IMAP
 * simulada con FakeMailboxClient (éxito + fallo).
 */
class EmailAccountsControllersTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailboxClient $fakeClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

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

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Buzón despacho',
            'email' => 'despacho@example.com',
            'imap_host' => 'imap.example.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'despacho@example.com',
            'imap_password' => 'AppPassword2026!',
            'is_active' => true,
        ], $overrides);
    }

    // ---- IndexController ----

    public function test_index_lists_only_own_accounts(): void
    {
        $user = $this->abogado();
        $other = $this->abogado();

        EmailAccount::factory()->count(2)->create(['user_id' => $user->id]);
        EmailAccount::factory()->create(['user_id' => $other->id]);

        $this->actingAs($user)
            ->get('/configuracion/email/cuentas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('email-accounts/index')
                ->has('accounts', 2)
            );
    }

    public function test_index_requires_email_use_permission(): void
    {
        $this->actingAs($this->contabilidad())
            ->get('/configuracion/email/cuentas')
            ->assertForbidden();
    }

    // ---- StoreController ----

    public function test_store_creates_account_encrypts_password_and_audits(): void
    {
        $user = $this->abogado();

        $this->actingAs($user)
            ->post('/configuracion/email/cuentas', $this->validPayload())
            ->assertRedirect(route('email-accounts.index'));

        $account = EmailAccount::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('despacho@example.com', $account->email);
        $this->assertSame('AppPassword2026!', $account->readDecryptedImapPassword());

        $raw = \DB::table('email_accounts')->where('id', $account->id)->value('imap_password_encrypted');
        $this->assertStringNotContainsString('AppPassword2026!', (string) $raw);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAccountCreated->value,
        ]);
    }

    public function test_store_validation_errors(): void
    {
        $this->actingAs($this->abogado())
            ->from('/configuracion/email/cuentas')
            ->post('/configuracion/email/cuentas', $this->validPayload([
                'email' => 'no-es-email',
                'imap_port' => 99999,
                'imap_encryption' => 'rot13',
                'imap_password' => '',
            ]))
            ->assertSessionHasErrors(['email', 'imap_port', 'imap_encryption', 'imap_password']);
    }

    public function test_store_requires_email_use_permission(): void
    {
        $this->actingAs($this->contabilidad())
            ->post('/configuracion/email/cuentas', $this->validPayload())
            ->assertForbidden();
    }

    // ---- UpdateController ----

    public function test_update_changes_label_keeps_password_when_blank(): void
    {
        $user = $this->abogado();
        $account = new EmailAccount([
            'user_id' => $user->id,
            'label' => 'Antigua',
            'email' => 'fija@example.com',
            'imap_host' => 'imap.example.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'fija@example.com',
            'is_active' => true,
        ]);
        $account->setImapPassword('OriginalSecret!');
        $account->save();

        $this->actingAs($user)
            ->put("/configuracion/email/cuentas/{$account->id}", [
                'label' => 'Renombrada',
                'imap_host' => 'imap.example.com',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'imap_username' => 'fija@example.com',
                'imap_password' => '',
                'is_active' => true,
            ])
            ->assertRedirect(route('email-accounts.index'));

        $account->refresh();
        $this->assertSame('Renombrada', $account->label);
        $this->assertSame('OriginalSecret!', $account->readDecryptedImapPassword());

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAccountUpdated->value,
        ]);
    }

    public function test_update_forbidden_for_other_users_account(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($intruder)
            ->put("/configuracion/email/cuentas/{$account->id}", [
                'label' => 'Hackeada',
                'imap_host' => 'imap.evil.com',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'imap_username' => 'x@evil.com',
            ])
            ->assertForbidden();
    }

    // ---- DestroyController ----

    public function test_destroy_deletes_own_account_and_audits(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->delete("/configuracion/email/cuentas/{$account->id}")
            ->assertRedirect(route('email-accounts.index'));

        // EmailAccount usa SoftDeletes: la fila permanece con deleted_at.
        $this->assertSoftDeleted('email_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAccountDeleted->value,
        ]);
    }

    public function test_destroy_forbidden_for_other_users_account(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($intruder)
            ->delete("/configuracion/email/cuentas/{$account->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('email_accounts', ['id' => $account->id]);
    }

    // ---- TestConnectionController ----

    public function test_test_connection_success_returns_inbox_count_and_audits(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $this->fakeClient->inboxCount = 42;

        $this->actingAs($user)
            ->postJson("/configuracion/email/cuentas/{$account->id}/test")
            ->assertOk()
            ->assertJson(['ok' => true, 'inbox_count' => 42]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAccountTested->value,
        ]);
    }

    public function test_test_connection_failure_returns_422(): void
    {
        $user = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);

        $failing = \Mockery::mock(MailboxClientInterface::class);
        $failing->shouldReceive('testConnection')
            ->andThrow(new \RuntimeException('Credenciales rechazadas por el servidor IMAP'));
        $this->app->instance(MailboxClientInterface::class, $failing);

        $this->actingAs($user)
            ->postJson("/configuracion/email/cuentas/{$account->id}/test")
            ->assertStatus(422)
            ->assertJson(['ok' => false])
            ->assertJsonFragment(['error' => 'Credenciales rechazadas por el servidor IMAP']);

        // El intento fallido también se audita.
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::EmailAccountTested->value,
        ]);
    }

    public function test_test_connection_forbidden_for_other_users_account(): void
    {
        $owner = $this->abogado();
        $intruder = $this->abogado();
        $account = EmailAccount::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($intruder)
            ->postJson("/configuracion/email/cuentas/{$account->id}/test")
            ->assertForbidden();
    }
}
