<?php

namespace App\Models;

use App\Enums\Jurisdiction;
use App\Enums\ProceedingPhase;
use App\Events\ProceedingTrialDateChanged;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Procedimiento judicial dentro de un expediente (CLAUDE.md sec. 7.7).
 *
 * Auditoría:
 *  - Creación: whitelist `jurisdiction`, `phase`, `status`.
 *  - `judgment_result` y `notes` son sensibles: no se duplican en logs.
 *
 * Eventos:
 *  - Si `trial_date` cambia, dispara `ProceedingTrialDateChanged` para que
 *    Fase 6 (recordatorios) lo pueda consumir.
 */
class Proceeding extends Model
{
    use Auditable;

    protected $table = 'proceedings';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'proceeding',
        'sensitive' => ['notes', 'judgment_result'],
        'created_log_keys' => ['jurisdiction', 'phase', 'status'],
    ];

    protected function casts(): array
    {
        return [
            'jurisdiction' => Jurisdiction::class,
            'phase' => ProceedingPhase::class,
            'admission_date' => 'date',
            'trial_date' => 'date',
            'judgment_date' => 'date',
            'appeal_deadline' => 'date',
            'apud_acta_required' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $proceeding): void {
            $changes = $proceeding->getChanges();
            if (! array_key_exists('trial_date', $changes)) {
                return;
            }

            $old = $proceeding->getRawOriginal('trial_date');
            $new = $proceeding->getAttributes()['trial_date'] ?? null;

            event(new ProceedingTrialDateChanged($proceeding, $old, $new));
        });
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }
}
