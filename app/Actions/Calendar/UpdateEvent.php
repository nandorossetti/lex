<?php

namespace App\Actions\Calendar;

use App\Models\Event;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Actualiza un Event y resincroniza reminders pendientes si cambió la base
 * temporal o la policy.
 */
class UpdateEvent
{
    public function __construct(private readonly ReminderScheduler $scheduler) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Event $event, array $data): Event
    {
        return DB::transaction(function () use ($event, $data): Event {
            $attributes = array_intersect_key(
                $data,
                array_flip([
                    'case_id',
                    'user_id',
                    'type',
                    'title',
                    'description',
                    'starts_at',
                    'ends_at',
                    'location',
                    'meeting_url',
                    'status',
                    'reminder_policy',
                ]),
            );

            if ($attributes !== []) {
                $event->fill($attributes);
                $event->save();
            }

            $this->scheduler->syncFor($event);

            return $event->fresh(['responsible', 'creator', 'reminders']) ?? $event;
        });
    }
}
