<?php

namespace App\Actions\Calendar;

use App\Enums\EventStatus;
use App\Enums\ReminderStatus;
use App\Models\Event;
use Illuminate\Support\Facades\DB;

/**
 * Cancela un Event (soft-cancel: status=cancelado) y limpia reminders
 * pendientes. No hace soft-delete: el evento queda en agenda con su badge
 * cancelado para histórico/auditoría.
 */
class CancelEvent
{
    public function __invoke(Event $event): Event
    {
        return DB::transaction(function () use ($event): Event {
            $event->forceFill([
                'status' => EventStatus::Cancelado->value,
            ])->save();

            $event->reminders()
                ->where('status', ReminderStatus::Pending->value)
                ->delete();

            return $event->fresh() ?? $event;
        });
    }
}
