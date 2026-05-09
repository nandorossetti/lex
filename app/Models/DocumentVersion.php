<?php

namespace App\Models;

use Database\Factories\DocumentVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versión de documento (append-only, CLAUDE.md sec. 7.9).
 *
 * Sin Auditable: cada subida nueva genera un audit `document.version_uploaded`
 * desde la action `UploadNewVersion`, no desde un hook de modelo (no
 * queremos auditar la creación de v1 dos veces).
 *
 * Sin `updated_at`: las versiones nunca se modifican.
 */
class DocumentVersion extends Model
{
    /** @use HasFactory<DocumentVersionFactory> */
    use HasFactory;

    protected $table = 'document_versions';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
