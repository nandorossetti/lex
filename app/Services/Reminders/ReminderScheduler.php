<?php

namespace App\Services\Reminders;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Models\Event;
use App\Models\Proceeding;
use App\Models\Reminder;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Sincroniza recordatorios pendientes (`status=pending`) con la política
 * declarada en el modelo padre.
 *
 * Diseño:
 *  - Idempotente. La unique compuesta (remindable_type, remindable_id,
 *    user_id, fires_at, channel) hace que llamadas concurrentes resulten
 *    en el mismo set de filas.
 *  - Solo toca reminders en `pending`: los `sent`, `dismissed` y `failed`
 *    permanecen intactos como rastro forense.
 *  - Calcula la fecha base según el tipo del modelo:
 *      Event       → starts_at
 *      Task        → due_at
 *      Proceeding  → trial_date (a 09:00 hora local del despacho)
 *  - Usa UPSERT (`insertOrIgnore` por la unique) en vez de
 *    `firstOrCreate`+loop para evitar race conditions cuando dos listeners
 *    corren a la vez.
 *
 * Defaults:
 *  - Si el modelo no declara `reminder_policy.days_before` se usa
 *    `lex.reminders.default_days_before` (CLAUDE.md: [30,15,7,3,1,0]).
 *  - El destinatario por defecto se infiere: Event.user_id, Task.assigned_to,
 *    Proceeding → case.responsible_user_id. Si no hay nadie, no se sincroniza.
 */
class ReminderScheduler
{
    /**
     * @param  array<int, int>|null  $policyOverride  política explícita (en días antes)
     * @param  int|null  $userIdOverride  destinatario explícito
     */
    public function syncFor(Model $remindable, ?array $policyOverride = null, ?int $userIdOverride = null): void
    {
        $base = $this->resolveBaseDate($remindable);
        if ($base === null) {
            // Sin fecha base → no hay nada que recordar. Limpiamos pendientes
            // huérfanos (e.g. tras borrar trial_date).
            $this->purgePendingRemindersNotIn($remindable, []);

            return;
        }

        $userId = $userIdOverride ?? $this->resolveUserId($remindable);
        if ($userId === null) {
            return;
        }

        $policy = $this->resolvePolicy($remindable, $policyOverride);

        $rows = [];
        $expectedFires = [];
        foreach ($policy as $daysBefore) {
            /** @var CarbonInterface $firesAt */
            $firesAt = $base->copy()->subDays((int) $daysBefore);
            $expectedFires[] = $firesAt->toDateTimeString();
            $rows[] = [
                'remindable_type' => $remindable::class,
                'remindable_id' => $remindable->getKey(),
                'user_id' => $userId,
                'fires_at' => $firesAt,
                'status' => ReminderStatus::Pending->value,
                'channel' => ReminderChannel::Database->value,
                'payload' => json_encode([
                    'title' => $this->resolveTitle($remindable),
                    'days_before' => (int) $daysBefore,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            // PostgreSQL: ON CONFLICT DO NOTHING via insertOrIgnore.
            DB::table('reminders')->insertOrIgnore($rows);
        }

        $this->purgePendingRemindersNotIn($remindable, $expectedFires);
    }

    /**
     * Borra (sólo) los reminders pendientes que YA no encajan en la nueva
     * política. Los `sent`/`dismissed`/`failed` se preservan siempre.
     *
     * @param  list<string>  $keepFiresAt  formato 'Y-m-d H:i:s' (TZ por defecto)
     */
    private function purgePendingRemindersNotIn(Model $remindable, array $keepFiresAt): void
    {
        $query = Reminder::query()
            ->where('remindable_type', $remindable::class)
            ->where('remindable_id', $remindable->getKey())
            ->where('status', ReminderStatus::Pending->value);

        if ($keepFiresAt === []) {
            $query->delete();

            return;
        }

        // Postgres: comparamos por timestamps; convertimos a Carbon para que
        // Eloquent serialice según la columna timestampTz.
        $keepCarbon = array_map(
            fn (string $s) => CarbonImmutable::parse($s),
            $keepFiresAt,
        );

        $query->whereNotIn('fires_at', $keepCarbon)->delete();
    }

    private function resolveBaseDate(Model $remindable): ?CarbonInterface
    {
        if ($remindable instanceof Event) {
            return $remindable->starts_at;
        }

        if ($remindable instanceof Task) {
            return $remindable->due_at;
        }

        if ($remindable instanceof Proceeding) {
            $date = $remindable->trial_date;
            if ($date === null) {
                return null;
            }

            // Proceeding.trial_date es DATE; usamos 09:00 local como hora
            // canónica de juicio para que los recordatorios no se disparen
            // a medianoche.
            return $date->copy()->setTime(9, 0, 0);
        }

        return null;
    }

    private function resolveUserId(Model $remindable): ?int
    {
        if ($remindable instanceof Event) {
            return $remindable->user_id !== null
                ? (int) $remindable->user_id
                : (int) $remindable->created_by;
        }

        if ($remindable instanceof Task) {
            return (int) $remindable->assigned_to;
        }

        if ($remindable instanceof Proceeding) {
            $case = $remindable->legalCase()->first();

            return $case?->responsible_user_id !== null
                ? (int) $case->responsible_user_id
                : null;
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function resolvePolicy(Model $remindable, ?array $override): array
    {
        if ($override !== null && isset($override['days_before']) && is_array($override['days_before'])) {
            return array_values(array_unique(array_map('intval', $override['days_before'])));
        }
        if ($override !== null && array_is_list($override)) {
            return array_values(array_unique(array_map('intval', $override)));
        }

        $declared = null;
        if ($remindable instanceof Event && $remindable->reminder_policy !== null) {
            $declared = $remindable->reminder_policy['days_before'] ?? null;
        }

        if (is_array($declared)) {
            return array_values(array_unique(array_map('intval', $declared)));
        }

        /** @var array<int, int> $default */
        $default = (array) config('lex.reminders.default_days_before', [30, 15, 7, 3, 1, 0]);

        return array_values(array_unique(array_map('intval', $default)));
    }

    private function resolveTitle(Model $remindable): string
    {
        if ($remindable instanceof Event) {
            return (string) $remindable->title;
        }
        if ($remindable instanceof Task) {
            return (string) $remindable->title;
        }
        if ($remindable instanceof Proceeding) {
            return 'Juicio / vista programada';
        }

        return 'Recordatorio';
    }
}
