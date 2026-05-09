<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fila individual de una importación (CLAUDE.md sec. 7.20 / Fase 9).
 *
 * `created_entity_type` + `created_entity_id` actúan como una mini-relación
 * polimórfica para apuntar al Client/Case generado por la fila. Útil para
 * trazabilidad en el preview tras la ejecución.
 */
class ImportRow extends Model
{
    use HasFactory;

    protected $table = 'import_rows';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'normalized_data' => 'array',
            'errors' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
