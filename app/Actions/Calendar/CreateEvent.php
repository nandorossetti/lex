<?php

namespace App\Actions\Calendar;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Crea un Event de agenda y sincroniza recordatorios en una transacción.
 */
class CreateEvent
{
    public function __construct(private readonly ReminderScheduler $scheduler) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(array $data, User $creator): Event
    {
        return DB::transaction(function () use ($data, $creator): Event {
            /** @var Event $event */
            $event = Event::query()->create([
                'case_id' => $data['case_id'] ?? null,
                'user_id' => $data['user_id'] ?? $creator->getKey(),
                'created_by' => $creator->getKey(),
                'type' => (string) $data['type'],
                'title' => (string) $data['title'],
                'description' => $data['description'] ?? null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'] ?? null,
                'location' => $data['location'] ?? null,
                'meeting_url' => $data['meeting_url'] ?? null,
                'status' => $data['status'] ?? EventStatus::Programado->value,
                'reminder_policy' => $data['reminder_policy'] ?? null,
            ]);

            $this->scheduler->syncFor($event);

            return $event->fresh(['responsible', 'creator', 'reminders']) ?? $event;
        });
    }
}
