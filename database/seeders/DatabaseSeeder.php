<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(CourtsSpainSeeder::class);

        if (App::environment(['local', 'testing'])) {
            $this->seedAdminUser();
        }
    }

    private function seedAdminUser(): void
    {
        // Permite override en CI/staging via env. En dev local hay un fallback documentado
        // en docs/despliegue.md; producción nunca pasa por aquí (gate en run()).
        $password = (string) (env('SEED_ADMIN_PASSWORD') ?: 'LexAdmin2026!');

        $admin = User::query()->firstOrNew(['email' => 'admin@lex.local']);
        $admin->fill([
            'name' => 'Administrador Lex',
            'password' => $password,
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        if (! $admin->hasRole(UserRole::Admin->value)) {
            $admin->assignRole(UserRole::Admin->value);
        }
    }
}
