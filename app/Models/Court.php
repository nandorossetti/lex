<?php

namespace App\Models;

use App\Enums\Jurisdiction;
use App\Support\Concerns\Auditable;
use Database\Factories\CourtFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catálogo de juzgados/tribunales (CLAUDE.md sec. 7.6).
 *
 * Datos públicos (no PII), por lo que `sensitive` queda vacío. La auditoría
 * solo es relevante para CRUD; la matriz `created_log_keys` recoge los campos
 * mínimos que ayudan a rastrear cómo se ha creado el catálogo.
 */
class Court extends Model
{
    /** @use HasFactory<CourtFactory> */
    use Auditable, HasFactory;

    protected $table = 'courts';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'court',
        'sensitive' => [],
        'created_log_keys' => ['type', 'jurisdiction', 'city'],
    ];

    protected function casts(): array
    {
        return [
            'jurisdiction' => Jurisdiction::class,
        ];
    }

    public function proceedings(): HasMany
    {
        return $this->hasMany(Proceeding::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'ILIKE', $like)
                ->orWhere('city', 'ILIKE', $like)
                ->orWhere('judicial_district', 'ILIKE', $like);
        });
    }
}
