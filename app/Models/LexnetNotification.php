<?php

namespace App\Models;

use App\Enums\LexnetMessageClass;
use App\Enums\LexnetNotificationStatus;
use Database\Factories\LexnetNotificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Notificación importada desde un ZIP de LexNET.
 *
 * El registro centraliza los metadatos del descriptor (órgano, NIG,
 * procedimiento, fechas) y referencia el conjunto de archivos del paquete
 * original. La auditoría no la lleva el trait `Auditable` porque las
 * acciones LexNET son específicas (uploaded/acknowledged/linked); se
 * graba manualmente desde los controllers/servicios para no contaminar
 * los logs con un genérico `lexnet.created` que no aporta información.
 */
class LexnetNotification extends Model
{
    /** @use HasFactory<LexnetNotificationFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'lexnet_notifications';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'message_class' => LexnetMessageClass::class,
            'status' => LexnetNotificationStatus::class,
            'issued_at' => 'datetime',
            'received_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    /** @return HasMany<LexnetNotificationFile> */
    public function files(): HasMany
    {
        return $this->hasMany(LexnetNotificationFile::class);
    }
}
