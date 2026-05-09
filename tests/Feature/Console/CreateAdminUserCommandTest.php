<?php

namespace Tests\Feature\Console;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Fase 10 — Comando `lex:create-admin` para bootstrappear el primer admin
 * en producción (DatabaseSeeder no siembra admin automáticamente en prod).
 *
 * Garantías cubiertas:
 *  - --help no persiste usuarios (no side effects).
 *  - Argumentos válidos crean User con rol `admin` (vía spatie/permission).
 *  - Validación de email malformado falla la ejecución.
 *  - Confirmación interactiva controla la sobrescritura del usuario existente.
 *  - El alta dispara el audit log automático del trait Auditable (`user.created`).
 *
 * Notas sobre la firma real del comando:
 *  - email: argumento posicional requerido.
 *  - --name: opcional (default = parte local del email).
 *  - --force: si NO se pasa y el email existe, pide confirmación interactiva.
 *  - El password se pide por stdin (NO argumento, NO option) — usamos
 *    `expectsQuestion` con la cadena exacta del prompt.
 */
class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Password que cumple la política `Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()`.
     * Generada al azar, no aparece en HIBP en el momento de escribir el test.
     */
    private const VALID_PASSWORD = 'Lex#Test-Bx9Q2pVm';

    public function test_command_help_does_not_create_user(): void
    {
        $before = User::count();

        $this->artisan('lex:create-admin', ['--help' => true])
            ->assertSuccessful();

        self::assertSame($before, User::count(), '--help no debe crear usuarios');
    }

    public function test_command_creates_admin_with_valid_input(): void
    {
        $this->artisan('lex:create-admin', ['email' => 'nuevo-admin@example.test', '--name' => 'Nuevo Admin'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', self::VALID_PASSWORD)
            ->assertSuccessful();

        $user = User::where('email', 'nuevo-admin@example.test')->first();

        self::assertNotNull($user, 'El comando debe crear el usuario');
        self::assertSame('Nuevo Admin', $user->name);
        self::assertTrue($user->is_active, 'Usuario debe quedar activo');
        self::assertNotNull(
            $user->email_verified_at,
            'El comando debe sellar email_verified_at para que Fortify permita login del primer admin.',
        );
        self::assertTrue($user->hasRole(UserRole::Admin->value), 'Debe tener rol admin');
        self::assertNotSame(self::VALID_PASSWORD, $user->password, 'Password debe quedar hasheada');
    }

    public function test_command_uses_email_local_part_as_default_name(): void
    {
        $this->artisan('lex:create-admin', ['email' => 'soporte@example.test'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', self::VALID_PASSWORD)
            ->assertSuccessful();

        $user = User::where('email', 'soporte@example.test')->firstOrFail();
        self::assertSame('soporte', $user->name);
    }

    public function test_command_rejects_duplicate_email_without_confirmation(): void
    {
        $this->artisan('lex:create-admin', ['email' => 'jefe@example.test'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', self::VALID_PASSWORD)
            ->assertSuccessful();

        // Segunda ejecución: el usuario ya existe y rechazamos el reset
        // interactivo. El comando devuelve FAILURE y no toca el usuario.
        $originalHash = User::where('email', 'jefe@example.test')->value('password');

        $this->artisan('lex:create-admin', ['email' => 'jefe@example.test'])
            ->expectsConfirmation(
                'Ya existe un usuario con email [jefe@example.test]. ¿Resetear su password y asegurar rol admin?',
                'no',
            )
            ->assertFailed();

        $newHash = User::where('email', 'jefe@example.test')->value('password');
        self::assertSame($originalHash, $newHash, 'Cancelar la confirmación no debe tocar el password');
        self::assertSame(1, User::where('email', 'jefe@example.test')->count(), 'No debe duplicarse el usuario');
    }

    public function test_command_force_flag_skips_confirmation_and_resets_password(): void
    {
        $existing = User::factory()->create([
            'email' => 'force@example.test',
            'is_active' => false,
        ]);
        // Sin rol admin previo.
        self::assertFalse($existing->hasRole(UserRole::Admin->value));

        $this->artisan('lex:create-admin', ['email' => 'force@example.test', '--force' => true])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', self::VALID_PASSWORD)
            ->assertSuccessful();

        $existing->refresh();
        self::assertTrue($existing->hasRole(UserRole::Admin->value), '--force debe asignar rol admin');
        self::assertTrue($existing->is_active, 'Usuario reset debe quedar activo');
    }

    public function test_command_validates_email_format(): void
    {
        $this->artisan('lex:create-admin', ['email' => 'esto-no-es-email'])
            ->expectsOutputToContain('Email no válido')
            ->assertFailed();

        self::assertSame(0, User::where('email', 'esto-no-es-email')->count());
    }

    public function test_command_fails_when_passwords_do_not_match(): void
    {
        $this->artisan('lex:create-admin', ['email' => 'mismatch@example.test'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', 'Otra-Distinta-9!ZQa')
            ->expectsOutputToContain('Las contraseñas no coinciden.')
            ->assertFailed();

        self::assertSame(0, User::where('email', 'mismatch@example.test')->count());
    }

    public function test_command_rejects_weak_password(): void
    {
        // Password demasiado corta y sin símbolos: debe fallar la validación
        // de `Password::min(12)->mixedCase()->letters()->numbers()->symbols()`.
        $this->artisan('lex:create-admin', ['email' => 'weak@example.test'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', 'short')
            ->expectsQuestion('Confirma la password', 'short')
            ->assertFailed();

        self::assertSame(0, User::where('email', 'weak@example.test')->count());
    }

    public function test_command_emits_audit_log_user_created(): void
    {
        AuditLog::query()->where('action', AuditAction::UserCreated->value)->delete();

        $this->artisan('lex:create-admin', ['email' => 'audit@example.test', '--name' => 'Audit User'])
            ->expectsQuestion('Password (no se muestra mientras escribes)', self::VALID_PASSWORD)
            ->expectsQuestion('Confirma la password', self::VALID_PASSWORD)
            ->assertSuccessful();

        $user = User::where('email', 'audit@example.test')->firstOrFail();

        $log = AuditLog::query()
            ->where('action', AuditAction::UserCreated->value)
            ->where('entity_type', User::class)
            ->where('entity_id', $user->id)
            ->latest('id')
            ->first();

        self::assertNotNull($log, 'Debe existir un audit log user.created tras la creación');

        // El trait Auditable usa una whitelist `created_log_keys` = ['is_active'].
        // PII (name/email) NO debe quedar en new_values del audit.
        $newValues = $log->new_values ?? [];
        if (is_string($newValues)) {
            $newValues = json_decode($newValues, true) ?? [];
        }

        self::assertArrayNotHasKey('email', $newValues, 'PII (email) no debe persistirse en audit_logs.new_values');
        self::assertArrayNotHasKey('name', $newValues, 'PII (name) no debe persistirse en audit_logs.new_values');
        self::assertArrayNotHasKey('password', $newValues, 'password NUNCA debe aparecer en audit_logs');
    }
}
