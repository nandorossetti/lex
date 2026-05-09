<?php

namespace App\Jobs;

use App\Enums\ReminderStatus;
use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Envía notificaciones para reminders cuyo `fires_at <= now()`.
 *
 * Diseño:
 *  - Lote de 100 por ejecución para acotar duración (scheduler cada 5 min).
 *  - PostgreSQL: usamos `lockForUpdate()` que en Postgres permite
 *    `SKIP LOCKED` si en el futuro hay varios workers concurrentes; aquí lo
 *    dejamos en `FOR UPDATE` clásico (un solo worker basta para el MVP).
 *  - Cada error individual marca el reminder como `failed` sin abortar el lote.
 *
 * Si el destinatario no existe (user borrado físicamente, situación que el
 * MVP intenta evitar), marcamos `failed` para que un humano investigue.
 */
class DispatchDueRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        DB::transaction(function (): void {
            $due = Reminder::query()
                ->where('status', ReminderStatus::Pending->value)
                ->where('fires_at', '<=', now())
                ->orderBy('fires_at')
                ->limit(100)
                ->lockForUpdate()
                ->get();

            foreach ($due as $reminder) {
                try {
                    $user = User::query()->find($reminder->user_id);
                    if ($user === null) {
                        $reminder->forceFill([
                            'status' => ReminderStatus::Failed->value,
                        ])->save();

                        continue;
                    }

                    Notification::send($user, new ReminderNotification($reminder));

                    $reminder->forceFill([
                        'status' => ReminderStatus::Sent->value,
                        'sent_at' => now(),
                    ])->save();
                } catch (Throwable $e) {
                    Log::warning('DispatchDueRemindersJob: reminder failed', [
                        'reminder_id' => $reminder->id,
                        'error' => $e->getMessage(),
                    ]);
                    $reminder->forceFill([
                        'status' => ReminderStatus::Failed->value,
                    ])->save();
                }
            }
        });
    }
}
