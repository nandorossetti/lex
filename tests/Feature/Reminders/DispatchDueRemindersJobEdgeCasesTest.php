<?php

namespace Tests\Feature\Reminders;

use App\Enums\ReminderStatus;
use App\Jobs\DispatchDueRemindersJob;
use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ramas de error/borde de `DispatchDueRemindersJob::handle()`:
 *  - destinatario inexistente (user borrado) → reminder `failed`, no notifica.
 *  - varios reminders vencidos en el mismo lote.
 *  - límite de 100 por ejecución.
 *  - el contenido de la notificación deriva del payload del reminder.
 *  - fires_at exactamente == now() entra en el lote (<=).
 */
class DispatchDueRemindersJobEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminder_marked_failed_when_notification_send_throws(): void
    {
        // Cubre el catch{} del job (línea 66-74): un fallo de envío marca el
        // reminder como failed sin abortar el lote ni reintentar.
        //
        // NOTA: la rama "user borrado" (líneas 52-57 del job) es inalcanzable
        // por esquema: `reminders.user_id` es cascadeOnDelete, así que nunca
        // existe un reminder apuntando a un user inexistente. La cobertura del
        // estado `failed` se ejerce por esta vía (excepción en el envío).
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        $okReminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subMinutes(2),
            'status' => ReminderStatus::Pending->value,
        ]);

        $failReminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subMinute(),
            'status' => ReminderStatus::Pending->value,
        ]);

        // El segundo envío lanza; el lote no debe abortar y el primero sí se
        // marca enviado.
        $calls = 0;
        Notification::shouldReceive('send')
            ->andReturnUsing(function () use (&$calls): void {
                $calls++;
                if ($calls === 2) {
                    throw new \RuntimeException('SMTP caído');
                }
            });

        (new DispatchDueRemindersJob)->handle();

        self::assertSame(ReminderStatus::Sent->value, $okReminder->fresh()->status->value);
        self::assertSame(ReminderStatus::Failed->value, $failReminder->fresh()->status->value);
        self::assertNull($failReminder->fresh()->sent_at);
    }

    public function test_multiple_due_reminders_all_dispatched(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            Reminder::factory()->create([
                'remindable_type' => Event::class,
                'remindable_id' => $event->id,
                'user_id' => $user->id,
                'fires_at' => now()->subMinutes($i),
                'status' => ReminderStatus::Pending->value,
            ]);
        }

        (new DispatchDueRemindersJob)->handle();

        Notification::assertSentToTimes($user, ReminderNotification::class, 5);
        self::assertSame(0, Reminder::query()
            ->where('status', ReminderStatus::Pending->value)
            ->count());
    }

    public function test_batch_is_capped_at_100(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        for ($i = 1; $i <= 105; $i++) {
            Reminder::factory()->create([
                'remindable_type' => Event::class,
                'remindable_id' => $event->id,
                'user_id' => $user->id,
                'fires_at' => now()->subSeconds($i + 1),
                'status' => ReminderStatus::Pending->value,
            ]);
        }

        (new DispatchDueRemindersJob)->handle();

        // Solo 100 procesados en una ejecución; 5 quedan pendientes.
        self::assertSame(100, Reminder::query()
            ->where('status', ReminderStatus::Sent->value)
            ->count());
        self::assertSame(5, Reminder::query()
            ->where('status', ReminderStatus::Pending->value)
            ->count());
    }

    public function test_fires_at_equal_to_now_is_included(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-05-17 12:00:00');

        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => '2026-05-17 12:00:00',
            'status' => ReminderStatus::Pending->value,
        ]);

        (new DispatchDueRemindersJob)->handle();

        $reminder->refresh();
        self::assertSame(ReminderStatus::Sent->value, $reminder->status->value);

        Carbon::setTestNow();
    }

    public function test_notification_database_payload_reflects_reminder(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subMinute(),
            'status' => ReminderStatus::Pending->value,
            'payload' => ['title' => 'Vista oral señalada', 'deep_link' => '/expedientes/1'],
        ]);

        (new DispatchDueRemindersJob)->handle();

        $stored = DB::table('notifications')
            ->where('notifiable_id', $user->id)
            ->first();

        self::assertNotNull($stored);
        $data = json_decode($stored->data, true);
        self::assertSame('Vista oral señalada', $data['title']);
        self::assertSame('/expedientes/1', $data['deep_link']);
        self::assertSame($reminder->id, $data['reminder_id']);
        self::assertSame(Event::class, $data['remindable_type']);
        self::assertSame($event->id, $data['remindable_id']);
    }

    public function test_notification_falls_back_to_default_title_when_payload_empty(): void
    {
        $notifiable = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $notifiable->id,
            'created_by' => $notifiable->id,
        ]);

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $notifiable->id,
            'payload' => null,
        ]);

        $notification = new ReminderNotification($reminder);

        self::assertSame(['database'], $notification->via($notifiable));

        $db = $notification->toDatabase($notifiable);
        self::assertSame('Recordatorio', $db['title']);
        self::assertNull($db['deep_link']);

        $mail = $notification->toMail($notifiable);
        $mailArray = $mail->toArray();
        self::assertSame('Recordatorio: Recordatorio', $mailArray['subject']);
    }
}
