<?php

namespace Tests\Feature\Reminders;

use App\Enums\ReminderStatus;
use App\Jobs\DispatchDueRemindersJob;
use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * `DispatchDueRemindersJob` envía notificaciones para reminders cuyo
 * `fires_at <= now()` y los marca como `sent`. No reenvía los ya enviados.
 */
class DispatchDueRemindersJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminders_are_dispatched_and_marked_sent(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDay(),
            'reminder_policy' => null,
        ]);

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subMinute(),
            'status' => ReminderStatus::Pending->value,
        ]);

        // Reminder futuro: NO debe enviarse
        $future = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->addHour(),
            'status' => ReminderStatus::Pending->value,
        ]);

        (new DispatchDueRemindersJob)->handle();

        Notification::assertSentTo($user, ReminderNotification::class);

        $reminder->refresh();
        self::assertSame(ReminderStatus::Sent->value, $reminder->status->value);
        self::assertNotNull($reminder->sent_at);

        $future->refresh();
        self::assertSame(ReminderStatus::Pending->value, $future->status->value);
    }

    public function test_already_sent_reminders_are_not_resent(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'reminder_policy' => null,
        ]);

        Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subDay(),
            'status' => ReminderStatus::Sent->value,
            'sent_at' => now()->subDay(),
        ]);

        (new DispatchDueRemindersJob)->handle();

        Notification::assertNothingSent();
    }
}
