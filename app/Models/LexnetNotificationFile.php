<?php

namespace App\Models;

use App\Enums\LexnetFileKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Archivo individual del paquete LexNET (descriptor, escrito, anexo,
 * acuse o firma). El binario vive en disco privado (`local_private` por
 * defecto). Si el usuario promociona el archivo al gestor documental, se
 * crea un `documents` en paralelo y se guarda la referencia aquí.
 */
class LexnetNotificationFile extends Model
{
    protected $table = 'lexnet_notification_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'kind' => LexnetFileKind::class,
            'size_bytes' => 'integer',
        ];
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(LexnetNotification::class, 'lexnet_notification_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
