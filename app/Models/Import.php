<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cabecera de importación CSV/Excel (CLAUDE.md sec. 7.19 / Fase 9).
 *
 * No se aplica el trait `Auditable` porque la creación se audita explícitamente
 * (`AuditAction::ImportCreated`) en StoreController y la ejecución en
 * ExecuteController. Mezclar ambos canales generaría logs duplicados.
 */
class Import extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'imports';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /** @return HasMany<ImportRow> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
