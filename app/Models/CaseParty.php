<?php

namespace App\Models;

use App\Enums\PartyRole;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Parte/profesional vinculado a un expediente (CLAUDE.md sec. 7.5).
 *
 * Restricción funcional: como mucho UNA fila con `party_type='cliente'` por
 * expediente. Implementada como índice único parcial en BD (migración Fase 3).
 *
 * `case` es palabra reservada de PHP — la relación se expone como
 * `legalCase()` y se conserva la columna `case_id` por compatibilidad con
 * la tabla `cases`.
 */
class CaseParty extends Model
{
    use Auditable, HasFactory;

    protected $table = 'case_parties';

    protected $guarded = [];

    /**
     * @var array<string, array<int, string>|string>
     */
    protected array $auditable = [
        'action_prefix' => 'case_party',
        // PII de terceros (procurador contrario, letrado contrario, perito,
        // testigo): no la persistimos en diffs aunque cambie. Bloqueante B-1
        // del audit Fase 3 obliga a auditar mutaciones; mantenemos PII fuera
        // del log y guardamos qué cambió a nivel estructural.
        'sensitive' => ['document_number', 'phone', 'email', 'address', 'notes'],
        'created_log_keys' => ['party_type', 'case_id'],
    ];

    protected function casts(): array
    {
        return [
            'party_type' => PartyRole::class,
        ];
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientContact::class, 'contact_id');
    }

    public function represented(): BelongsTo
    {
        return $this->belongsTo(self::class, 'represented_party_id');
    }

    /**
     * Partes que tienen a esta como representada (p.ej. procurador → cliente).
     */
    public function representatives(): HasMany
    {
        return $this->hasMany(self::class, 'represented_party_id');
    }
}
