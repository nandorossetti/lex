<?php

namespace App\Models;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Support\Concerns\Auditable;
use Database\Factories\CommunicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Comunicación registrada en el timeline de un expediente
 * (CLAUDE.md sec. 5 Fase 5 + sec. 7.10).
 *
 * Auditoría:
 *  - `summary` y `next_action` pueden contener PII (nombres, importes,
 *    fragmentos de conversación) — se redactan en audit_logs.
 *  - `subject` no se considera PII estructural (es un asunto operativo).
 *  - En creación solo se loggean las claves operativas de `created_log_keys`
 *    (`type`, `direction`, `visibility`).
 */
class Communication extends Model
{
    /** @use HasFactory<CommunicationFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'communications';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'communication',
        'sensitive' => ['summary', 'next_action'],
        'created_log_keys' => ['type', 'direction', 'visibility'],
    ];

    protected function casts(): array
    {
        return [
            'type' => CommunicationType::class,
            'direction' => CommunicationDirection::class,
            'visibility' => CommunicationVisibility::class,
            'occurred_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientContact::class, 'contact_id');
    }

    /** @return BelongsToMany<Document> */
    public function attachments(): BelongsToMany
    {
        // El pivot solo tiene `created_at` (sin updated_at) y la BD lo
        // rellena con `useCurrent`, así que no usamos withTimestamps().
        return $this->belongsToMany(
            Document::class,
            'communication_attachments',
            'communication_id',
            'document_id',
        );
    }
}
