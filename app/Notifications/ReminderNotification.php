<?php

namespace App\Notifications;

use App\Models\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificación de recordatorio (Fase 6).
 *
 * Canal `database` (campana del topbar). El canal `email` queda preparado
 * pero no se activa hasta Fase 10 (devops/observability) — no enviamos
 * emails en testing/staging por defecto.
 */
class ReminderNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Reminder $reminder) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $payload = (array) ($this->reminder->payload ?? []);

        return [
            'title' => $payload['title'] ?? 'Recordatorio',
            'fires_at' => optional($this->reminder->fires_at)->toIso8601String(),
            'deep_link' => $payload['deep_link'] ?? null,
            'reminder_id' => $this->reminder->id,
            'remindable_type' => $this->reminder->remindable_type,
            'remindable_id' => $this->reminder->remindable_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payload = (array) ($this->reminder->payload ?? []);
        $title = $payload['title'] ?? 'Recordatorio';

        return (new MailMessage)
            ->subject('Recordatorio: '.$title)
            ->line($title);
    }
}
