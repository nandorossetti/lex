<?php

namespace App\Listeners;

use App\Enums\EventType;
use App\Events\ProceedingTrialDateChanged;
use App\Models\Event;
use App\Services\Reminders\ReminderScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cuando cambia `proceedings.trial_date`:
 *  - Si la nueva fecha es null y existía un evento de agenda asociado, lo
 *    cancelamos (status=cancelado) en vez de borrarlo (audit + memoria
 *    histórica).
 *  - Si hay nueva fecha:
 *      · Localizamos el Event de agenda asociado al case_id con tipo=juicio
 *        (1:1 por procedimiento via `metadata` JSON futuro). Para el MVP
 *        usamos descripción canónica `proceeding_id={id}` para identificarlo
 *        sin migrar columna.
 *      · Si existe, actualizamos starts_at = trial_date 09:00 local.
 *      · Si no existe, lo creamos.
 *  - Reminders del Event se resync por `static::saved` del modelo Event,
 *    pero los disparamos también explícitamente para asegurar idempotencia
 *    cuando el listener se ejecuta antes que se publiquen los eventos del
 *    modelo Eloquent.
 */
class CreateOrUpdateTrialEvent
{
    public function __construct(private readonly ReminderScheduler $scheduler) {}

    public function handle(ProceedingTrialDateChanged $event): void
    {
        $proc = $event->proceeding;
        if ($proc->case_id === null) {
            return;
        }

        $marker = $this->marker($proc->id);
        $newDate = $event->newDate;

        DB::transaction(function () use ($proc, $marker, $newDate): void {
            /** @var Event|null $agendaEvent */
            $agendaEvent = Event::query()
                ->where('case_id', $proc->case_id)
                ->where('type', EventType::Juicio->value)
                ->where('description', $marker)
                ->first();

            if ($newDate === null) {
                if ($agendaEvent !== null) {
                    $agendaEvent->forceFill(['status' => 'cancelado'])->save();
                    $this->scheduler->syncFor($agendaEvent);
                }

                return;
            }

            // Construir starts_at = trial_date 09:00 local.
            $startsAt = $this->normalizeStart($newDate);

            $case = $proc->legalCase()->first();
            $userId = $case?->responsible_user_id;

            $title = 'Juicio'.($proc->procedure_number ? ' '.$proc->procedure_number : '');

            if ($agendaEvent === null) {
                /** @var Event $created */
                $created = Event::query()->create([
                    'case_id' => $proc->case_id,
                    'user_id' => $userId,
                    'created_by' => $userId ?? $case?->created_by ?? 1,
                    'type' => EventType::Juicio->value,
                    'title' => $title,
                    'description' => $marker,
                    'starts_at' => $startsAt,
                    'status' => 'programado',
                    'reminder_policy' => null,
                ]);
                $this->scheduler->syncFor($created);

                return;
            }

            $agendaEvent->forceFill([
                'starts_at' => $startsAt,
                'title' => $title,
                'user_id' => $userId,
            ])->save();
            $this->scheduler->syncFor($agendaEvent);
        });
    }

    private function marker(int $procId): string
    {
        return 'proceeding_id='.$procId;
    }

    private function normalizeStart(mixed $value): CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::parse($value->format('Y-m-d'))->setTime(9, 0, 0);
        }

        return CarbonImmutable::parse((string) $value)->setTime(9, 0, 0);
    }
}
