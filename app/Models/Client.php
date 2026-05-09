<?php

namespace App\Models;

use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\ContactChannel;
use App\Support\Concerns\Auditable;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Cliente del despacho (CLAUDE.md sec. 7.2).
 *
 * - Tipos: persona física, persona jurídica, autónomo, comunidad de
 *   propietarios, administración, otro.
 * - Soporta múltiples contactos relacionados (`client_contacts`).
 * - Auditoría automática vía trait Auditable; los campos `notes`,
 *   `fiscal_address` y `notification_address` se redactan en los logs.
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'clients';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'client',
        'sensitive' => ['notes', 'fiscal_address', 'notification_address'],
        // PII (name, surname, document_number, business_name, dirección, etc.) NO se
        // duplica en audit_logs. La fila ya existe en `clients` y la trazabilidad
        // se mantiene por entity_id. En `created` solo guardamos claves operativas.
        'created_log_keys' => ['type', 'document_type'],
    ];

    protected function casts(): array
    {
        return [
            'type' => ClientType::class,
            'document_type' => ClientDocumentType::class,
            'preferred_contact_channel' => ContactChannel::class,
            'fiscal_address' => 'array',
            'notification_address' => 'array',
            'birth_date' => 'date',
            'data_protection_notice_delivered_at' => 'datetime',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Nombre legible para listados y enlaces. Combina según el tipo:
     *  - persona física / autónomo → name + surname
     *  - persona jurídica / comunidad / administración → business_name
     *  - "otro" o ausente → fallback a business_name → name → document_number.
     */
    public function getDisplayNameAttribute(): string
    {
        $type = $this->type instanceof ClientType ? $this->type : ClientType::tryFrom((string) $this->type);

        if ($type !== null && $type->isIndividual()) {
            $parts = array_filter([$this->name, $this->surname], fn ($v) => $v !== null && $v !== '');
            if ($parts !== []) {
                return trim(implode(' ', $parts));
            }
        }

        if (! empty($this->business_name)) {
            return (string) $this->business_name;
        }

        $parts = array_filter([$this->name, $this->surname], fn ($v) => $v !== null && $v !== '');
        if ($parts !== []) {
            return trim(implode(' ', $parts));
        }

        return (string) ($this->document_number ?? '');
    }

    /**
     * Búsqueda libre por nombre, apellidos, razón social o número de documento.
     * Se aprovecha el índice GIN tsvector creado en la migración para textos.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $inner) use ($like) {
            $inner->where('name', 'ILIKE', $like)
                ->orWhere('surname', 'ILIKE', $like)
                ->orWhere('business_name', 'ILIKE', $like)
                ->orWhere('document_number', 'ILIKE', $like)
                ->orWhereExists(function ($sub) use ($like) {
                    $sub->select(DB::raw(1))
                        ->from('client_contacts')
                        ->whereColumn('client_contacts.client_id', 'clients.id')
                        ->where(function ($q) use ($like) {
                            $q->where('email', 'ILIKE', $like)
                                ->orWhere('phone', 'ILIKE', $like);
                        });
                });
        });
    }

    public function scopeWhereDocument(Builder $query, ?string $type, ?string $number): Builder
    {
        if ($type === null || $number === null || $number === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('document_type', strtolower($type))
            ->where('document_number', strtoupper(trim($number)));
    }
}
