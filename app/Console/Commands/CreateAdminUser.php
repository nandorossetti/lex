<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Crea (o actualiza) un usuario con rol `admin` en producción.
 *
 * En producción NO se siembra automáticamente ningún admin (gate en
 * DatabaseSeeder). Este comando es la vía oficial para bootstrappear el
 * primer administrador en un servidor recién desplegado.
 *
 * Uso:
 *     php artisan lex:create-admin admin@tudespacho.es --name="Administrador"
 *
 * El comando pide la contraseña por stdin (NO se acepta como argumento para
 * evitar que quede en el shell history). La password debe cumplir las reglas
 * de Laravel Password::defaults() configuradas en AppServiceProvider.
 */
class CreateAdminUser extends Command
{
    protected $signature = 'lex:create-admin
                            {email : Email del administrador}
                            {--name= : Nombre completo (default: usa la parte local del email)}
                            {--force : No pedir confirmación si el usuario ya existe}';

    protected $description = 'Crea o actualiza un usuario con rol admin en producción.';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: explode('@', $email)[0]);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("Email no válido: {$email}");

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();
        if ($existing && ! $this->option('force')) {
            if (! $this->confirm("Ya existe un usuario con email [{$email}]. ¿Resetear su password y asegurar rol admin?", false)) {
                $this->warn('Cancelado.');

                return self::FAILURE;
            }
        }

        $password = (string) $this->secret('Password (no se muestra mientras escribes)');
        $confirm = (string) $this->secret('Confirma la password');

        if ($password !== $confirm) {
            $this->error('Las contraseñas no coinciden.');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', PasswordRule::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()]],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_active' => true,
            ],
        );

        // `email_verified_at` no está en $fillable: forzamos el sello para que
        // Fortify no exija verificación al primer admin de un entorno recién
        // desplegado.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if (! $user->hasRole(UserRole::Admin->value)) {
            $user->assignRole(UserRole::Admin->value);
        }

        $this->info("Usuario admin {$user->email} listo (id={$user->id}).");
        $this->line('Recordatorios:');
        $this->line('  · La password queda hasheada. No se mostrará de nuevo.');
        $this->line('  · Activa 2FA en /settings/security tras el primer login.');
        $this->line('  · Si es el primer admin del entorno, comprueba que ningún otro usuario tiene el rol.');

        return self::SUCCESS;
    }
}
