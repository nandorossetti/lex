<?php

namespace Tests\Feature\Auth;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveUserCannotAuthenticateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_is_active_false_cannot_login(): void
    {
        $user = User::factory()->create([
            'email' => 'inactivo@lex.local',
            'password' => 'PassSegura1!',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => 'inactivo@lex.local',
            'password' => 'PassSegura1!',
        ]);

        $this->assertGuest();

        // Login fallido debe quedar auditado para detectar abuso de cuenta deshabilitada.
        $log = AuditLog::query()
            ->where('action', AuditAction::AuthFailed->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'auth.failed must be recorded when inactive user tries to log in');
    }

    public function test_user_with_disabled_at_set_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'baja@lex.local',
            'password' => 'PassSegura1!',
            'is_active' => true,
            'disabled_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => 'baja@lex.local',
            'password' => 'PassSegura1!',
        ]);

        $this->assertGuest();
    }

    public function test_active_user_with_correct_credentials_logs_in(): void
    {
        $user = User::factory()->create([
            'email' => 'activo@lex.local',
            'password' => 'PassSegura1!',
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => 'activo@lex.local',
            'password' => 'PassSegura1!',
        ]);

        $this->assertAuthenticatedAs($user);
    }
}
