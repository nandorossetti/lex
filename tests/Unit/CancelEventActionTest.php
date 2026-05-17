<?php

namespace Tests\Unit;

use App\Actions\Calendar\CancelEvent;
use App\Enums\EventStatus;
use App\Enums\ReminderStatus;
use App\Models\Event;
use App\Models\Reminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura directa de App\Actions\Calendar\CancelEvent: soft-cancel del
 * evento (status=cancelado, sin soft-delete) y purga de reminders pendientes
 * preservando los ya enviados.
 */
class CancelEventActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancels_event_and_deletes_only_pending_reminders(): void
    {
        $event = Event::factory()->create([
            'status' => EventStatus::Programado->value,
        ]);

        $pending = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'status' => ReminderStatus::Pending->value,
        ]);

        $sent = Reminder::factory()->sent()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
        ]);

        $result = app(CancelEvent::class)($event);

        self::assertSame(EventStatus::Cancelado, $result->status);
        self::assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelado->value,
        ]);

        // El evento NO se soft-borra: queda en agenda con badge cancelado.
        self::assertNull($event->fresh()?->getAttribute('deleted_at'));

        $this->assertDatabaseMissing('reminders', ['id' => $pending->id]);
        $this->assertDatabaseHas('reminders', ['id' => $sent->id]);
    }

    public function test_cancel_is_idempotent_on_already_cancelled_event(): void
    {
        $event = Event::factory()->create([
            'status' => EventStatus::Cancelado->value,
        ]);

        $result = app(CancelEvent::class)($event);

        self::assertSame(EventStatus::Cancelado, $result->status);
    }
}
