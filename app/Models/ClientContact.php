<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Database\Factories\ClientContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Contacto asociado a un cliente (CLAUDE.md sec. 7.3).
 *
 * Restricción funcional: como máximo un contacto principal por cliente.
 * El índice único parcial `client_contacts_one_primary` lo garantiza a
 * nivel de BD; el observer en `booted()` desmarca automáticamente al
 * primario anterior cuando se promueve uno nuevo, evitando 23505.
 */
class ClientContact extends Model
{
    /** @use HasFactory<ClientContactFactory> */
    use Auditable, HasFactory;

    protected $table = 'client_contacts';

    protected $guarded = [];

    /** @var array<string, string> */
    protected array $auditable = [
        'action_prefix' => 'client_contact',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected static function booted(): void
    {
        // Antes de guardar (creating/updating), si el contacto se marca como primario
        // desmarcamos los demás contactos del mismo cliente para no chocar con el
        // índice único parcial. Hacemos UPDATE directo (no Eloquent) para evitar
        // disparar eventos en cadena.
        $demoteOthers = function (self $contact): void {
            if (! $contact->is_primary) {
                return;
            }

            DB::transaction(function () use ($contact): void {
                $query = DB::table('client_contacts')
                    ->where('client_id', $contact->client_id)
                    ->where('is_primary', true);

                if ($contact->exists && $contact->getKey() !== null) {
                    $query->where('id', '!=', $contact->getKey());
                }

                $query->update(['is_primary' => false, 'updated_at' => now()]);
            });
        };

        static::creating($demoteOthers);
        static::updating($demoteOthers);
    }
}
