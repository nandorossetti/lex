<?php

namespace Tests\Feature\Calendar;

use App\Enums\EventType;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cambiar `starts_at` o `reminder_policy` recalcula reminders sin duplicar
 * (UPSERT idempotente por la unique compuesta de la migración).
 */
class EventUpdateResyncsRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_changing_starts_at_recalculates_reminders(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $original = now()->addDays(15)->startOfMinute();

        $this->actingAs($admin)
            ->post(route('events.store'), [
                'type' => EventType::Vista->value,
                'title' => 'Vista',
                'starts_at' => $original->toIso8601String(),
                'user_id' => $admin->id,
                'reminder_policy' => ['days_before' => [7, 1]],
            ])
            ->assertRedirect();

        $event = Event::query()->where('title', 'Vista')->firstOrFail();
        self::assertSame(2, $event->reminders()->count());

        $newStart = $original->copy()->addDays(5);

        $this->actingAs($admin)
            ->put(route('events.update', $event), [
                'starts_at' => $newStart->toIso8601String(),
            ])
            ->assertRedirect();

        $event->refresh();
        $reminders = $event->reminders()->orderBy('fires_at')->get();
        self::assertCount(2, $reminders);

        self::assertEqualsWithDelta(
            $newStart->copy()->subDays(7)->timestamp,
            $reminders[0]->fires_at->timestamp,
            60,
        );
        self::assertEqualsWithDelta(
            $newStart->copy()->subDays(1)->timestamp,
            $reminders[1]->fires_at->timestamp,
            60,
        );
    }

    public function test_changing_policy_adds_and_removes(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $start = now()->addDays(20)->startOfMinute();

        $this->actingAs($admin)
            ->post(route('events.store'), [
                'type' => EventType::Reunion->value,
                'title' => 'Cambio policy',
                'starts_at' => $start->toIso8601String(),
                'user_id' => $admin->id,
                'reminder_policy' => ['days_before' => [7, 3, 1]],
            ])
            ->assertRedirect();

        $event = Event::query()->where('title', 'Cambio policy')->firstOrFail();
        self::assertSame(3, $event->reminders()->count());

        // Reducimos política a [1, 0]: debe añadir 0 y eliminar 7,3.
        $this->actingAs($admin)
            ->put(route('events.update', $event), [
                'reminder_policy' => ['days_before' => [1, 0]],
            ])
            ->assertRedirect();

        $event->refresh();
        $reminders = $event->reminders()->orderBy('fires_at')->get();

        self::assertCount(2, $reminders);
        self::assertEqualsWithDelta(
            $start->copy()->subDays(1)->timestamp,
            $reminders[0]->fires_at->timestamp,
            60,
        );
        self::assertEqualsWithDelta(
            $start->timestamp,
            $reminders[1]->fires_at->timestamp,
            60,
        );
    }
}
