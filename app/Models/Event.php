<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Support\Concerns\Auditable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Evento de agenda (CLAUDE.md sec. 7.11 / Fase 6).
 *
 * Auditoría:
 *  - `description` y `meeting_url` pueden contener PII (notas internas,
 *    enlaces a Zoom/Meet con tokens) — se redactan en audit_logs.
 *  - En creación solo se loggean `type` y `status` (whitelist).
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'events';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'event',
        'sensitive' => ['description', 'meeting_url'],
        'created_log_keys' => ['type', 'status'],
    ];

    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminder_policy' => 'array',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<Reminder> */
    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'remindable');
    }
}
