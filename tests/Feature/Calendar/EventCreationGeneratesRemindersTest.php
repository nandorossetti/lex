<?php

namespace Tests\Feature\Calendar;

use App\Enums\EventType;
use App\Enums\ReminderStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Crear un evento dispara `ReminderScheduler::syncFor()` via listener.
 *
 *  - Si payload trae `reminder_policy.days_before`, los reminders se generan
 *    a partir de esa lista.
 *  - Si no trae nada, se aplica `lex.reminders.default_days_before`.
 *  - status=pending, user_id=responsible, channel=database por defecto.
 *  - fires_at = starts_at - N días (N=0 → mismo día).
 */
class EventCreationGeneratesRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_event_with_explicit_policy_generates_reminders(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $startsAt = now()->addDays(15)->startOfMinute();

        $this->actingAs($admin)
            ->post(route('events.store'), [
                'type' => EventType::Reunion->value,
                'title' => 'Reunión cliente',
                'starts_at' => $startsAt->toIso8601String(),
                'user_id' => $admin->id,
                'reminder_policy' => ['days_before' => [7, 1, 0]],
            ])
            ->assertRedirect();

        $event = Event::query()->where('title', 'Reunión cliente')->firstOrFail();

        $reminders = Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->orderBy('fires_at')
            ->get();

        self::assertCount(3, $reminders);

        foreach ($reminders as $r) {
            self::assertSame(ReminderStatus::Pending->value, $r->status->value);
            self::assertSame($admin->id, (int) $r->user_id);
        }

        // fires_at = starts_at menos N días (en orden ascendente: 7 días antes,
        // 1 día antes, mismo día).
        self::assertEqualsWithDelta(
            $startsAt->copy()->subDays(7)->timestamp,
            $reminders[0]->fires_at->timestamp,
            60,
        );
        self::assertEqualsWithDelta(
            $startsAt->copy()->subDays(1)->timestamp,
            $reminders[1]->fires_at->timestamp,
            60,
        );
        self::assertEqualsWithDelta(
            $startsAt->timestamp,
            $reminders[2]->fires_at->timestamp,
            60,
        );
    }

    public function test_event_without_policy_uses_default_config(): void
    {
        config()->set('lex.reminders.default_days_before', [3, 1]);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->post(route('events.store'), [
                'type' => EventType::Reunion->value,
                'title' => 'Sin política propia',
                'starts_at' => now()->addDays(10)->toIso8601String(),
                'user_id' => $admin->id,
            ])
            ->assertRedirect();

        $event = Event::query()->where('title', 'Sin política propia')->firstOrFail();

        self::assertSame(2, $event->reminders()->count(),
            'Sin reminder_policy debe usar lex.reminders.default_days_before');
    }
}
