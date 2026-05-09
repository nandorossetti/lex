<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LastLoginRecordedTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_updates_last_login_at_and_ip(): void
    {
        $user = User::factory()->create([
            'email' => 'mar@lex.local',
            'password' => 'PassSegura1!',
            'last_login_at' => null,
            'last_login_ip' => null,
        ]);

        $this->post(route('login.store'), [
            'email' => 'mar@lex.local',
            'password' => 'PassSegura1!',
        ]);

        $this->assertAuthenticatedAs($user);

        $user->refresh();

        self::assertNotNull($user->last_login_at, 'last_login_at must be set after successful login');
        self::assertNotNull($user->last_login_ip, 'last_login_ip must be set after successful login');
        self::assertSame('127.0.0.1', $user->last_login_ip);
    }
}
