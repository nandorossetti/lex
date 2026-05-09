<?php

namespace App\Models;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Enums\MigrationReviewStatus;
use App\Support\Concerns\Auditable;
use Database\Factories\LegalCaseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Hash;

/**
 * Expediente jurídico (CLAUDE.md sec. 7.4).
 *
 * `case` es palabra reservada de PHP, por lo que el modelo Eloquent se llama
 * `LegalCase` y declara explícitamente la tabla `cases`.
 *
 * Auditoría:
 *  - Creación: solo se registran las claves operativas de `created_log_keys`.
 *  - Sensibles (`title`, `subject`, `description`, `notes`): nunca se duplican
 *    en `audit_logs` (la fila `cases` ya existe y la trazabilidad va por
 *    `entity_id`).
 */
class LegalCase extends Model
{
    /** @use HasFactory<LegalCaseFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'cases';

    protected $guarded = [];

    /** Nunca expone el hash en serializaciones (Inertia, JSON). */
    protected $hidden = ['access_password_hash'];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'case',
        'sensitive' => ['title', 'subject', 'description', 'notes', 'access_password_hash'],
        'created_log_keys' => ['legal_area', 'status', 'confidentiality_level'],
    ];

    protected function casts(): array
    {
        return [
            'legal_area' => LegalArea::class,
            'status' => CaseStatus::class,
            'priority' => CasePriority::class,
            'confidentiality_level' => ConfidentialityLevel::class,
            'migration_review_status' => MigrationReviewStatus::class,
            'opened_at' => 'date',
            'closed_at' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(CaseParty::class, 'case_id');
    }

    public function proceedings(): HasMany
    {
        return $this->hasMany(Proceeding::class, 'case_id');
    }

    /*
     * Relaciones futuras (Fases 4+). Las clases destino aún no existen, así
     * que se declaran como string. El uso real llegará con su fase.
     */

    /** @return HasMany<Model> */
    public function documents(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Document';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function communications(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Communication';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function events(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Event';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function tasks(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Task';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function provisions(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Provision';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function payments(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Payment';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function expenses(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Expense';

        return $this->hasMany($cls, 'case_id');
    }

    /** @return HasMany<Model> */
    public function invoices(): HasMany
    {
        /** @var class-string<Model> $cls */
        $cls = 'App\\Models\\Invoice';

        return $this->hasMany($cls, 'case_id');
    }

    // -----------------------------------------------------------------
    // Scopes / búsqueda
    // -----------------------------------------------------------------

    public function isArchived(): bool
    {
        $current = $this->status instanceof CaseStatus
            ? $this->status
            : CaseStatus::tryFrom((string) $this->status);

        return $current === CaseStatus::Archivado;
    }

    // -----------------------------------------------------------------
    // Contraseña de acceso (especialmente protegido)
    // -----------------------------------------------------------------

    /**
     * Indica si la confidencialidad obliga a establecer / verificar
     * contraseña antes de ver el expediente.
     */
    public function requiresAccessPassword(): bool
    {
        $level = $this->confidentiality_level instanceof ConfidentialityLevel
            ? $this->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $this->confidentiality_level);

        return $level === ConfidentialityLevel::EspecialmenteProtegido;
    }

    /** Si el expediente ya tiene una contraseña establecida. */
    public function hasAccessPassword(): bool
    {
        return ! empty($this->access_password_hash);
    }

    /**
     * Establece (o reemplaza) la contraseña de acceso. La cadena en claro
     * NUNCA se almacena: se hashea con bcrypt vía `Hash::make`.
     */
    public function setAccessPassword(string $password): void
    {
        $this->access_password_hash = Hash::make($password);
    }

    /** Limpia la contraseña (acción admin con auditoría obligatoria). */
    public function clearAccessPassword(): void
    {
        $this->access_password_hash = null;
    }

    /** Verifica una contraseña en claro contra el hash almacenado. */
    public function verifyAccessPassword(string $password): bool
    {
        if (empty($this->access_password_hash)) {
            return false;
        }

        return Hash::check($password, $this->access_password_hash);
    }

    /**
     * Búsqueda libre sobre número, número legado, título y asunto, usando
     * el índice GIN tsvector (`cases_search_idx`, migración Fase 3).
     *
     * Si el término no es válido para `plainto_tsquery` (cadena vacía), no
     * filtra. Nada se concatena directamente al SQL para evitar inyección.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->whereRaw(
            "to_tsvector('spanish', coalesce(number,'') || ' ' || coalesce(legacy_number,'') || ' ' || coalesce(title,'') || ' ' || coalesce(subject,'')) @@ plainto_tsquery('spanish', ?)",
            [$term],
        );
    }

    public function scopeFilterByStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || $status === '') {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeFilterByLegalArea(Builder $query, ?string $area): Builder
    {
        if ($area === null || $area === '') {
            return $query;
        }

        return $query->where('legal_area', $area);
    }

    public function scopeFilterByResponsible(Builder $query, int|string|null $userId): Builder
    {
        if ($userId === null || $userId === '') {
            return $query;
        }

        return $query->where('responsible_user_id', (int) $userId);
    }
}
