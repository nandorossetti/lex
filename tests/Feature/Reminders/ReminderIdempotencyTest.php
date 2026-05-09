<?php

namespace Tests\Feature\Reminders;

use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `ReminderScheduler::syncFor()` debe ser idempotente: llamarlo dos veces
 * consecutivas con la misma política produce exactamente el mismo set de
 * reminders, sin duplicados (clave única compuesta + UPSERT).
 */
class ReminderIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_calling_sync_twice_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(20),
            'reminder_policy' => ['days_before' => [7, 3, 0]],
        ]);

        /** @var ReminderScheduler $scheduler */
        $scheduler = app(ReminderScheduler::class);

        $scheduler->syncFor($event);
        $countAfterFirst = Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->count();

        self::assertSame(3, $countAfterFirst);

        $scheduler->syncFor($event);
        $countAfterSecond = Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->count();

        self::assertSame(3, $countAfterSecond,
            'Sync repetido no debe duplicar reminders');
    }
}
