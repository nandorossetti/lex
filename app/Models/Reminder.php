<?php

namespace App\Models;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use Database\Factories\ReminderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Recordatorio polimórfico (Fase 6).
 *
 * Sin Auditable: el padre (Event/Task/Proceeding) ya audita sus cambios y el
 * volumen de inserciones automáticas (1 evento ≈ 6 reminders) saturaría
 * `audit_logs` con datos de alto volumen y bajo valor forense.
 */
class Reminder extends Model
{
    /** @use HasFactory<ReminderFactory> */
    use HasFactory;

    protected $table = 'reminders';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fires_at' => 'datetime',
            'sent_at' => 'datetime',
            'payload' => 'array',
            'status' => ReminderStatus::class,
            'channel' => ReminderChannel::class,
        ];
    }

    /** @return MorphTo<Model, Reminder> */
    public function remindable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
