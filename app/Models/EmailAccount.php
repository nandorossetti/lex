<?php

namespace App\Models;

use App\Enums\EmailAccountEncryption;
use Database\Factories\EmailAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cuenta IMAP del usuario. La contraseña se almacena cifrada
 * mediante el cast `encrypted` — si APP_KEY rota, las contraseñas
 * existentes dejan de poder descifrarse y el usuario tendrá que
 * re-introducirlas.
 *
 * Nunca exponer `imap_password_encrypted` en respuestas Inertia ni
 * logs: el atributo está oculto por `$hidden`.
 */
class EmailAccount extends Model
{
    /** @use HasFactory<EmailAccountFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'email_accounts';

    protected $guarded = [];

    /** @var array<int, string> */
    protected $hidden = ['imap_password_encrypted'];

    protected function casts(): array
    {
        return [
            'imap_password_encrypted' => 'encrypted',
            'imap_encryption' => EmailAccountEncryption::class,
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<EmailMessage> */
    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    /**
     * Devuelve la contraseña en claro. Solo debe llamarse desde el
     * servicio IMAP en el momento exacto de abrir conexión y nunca
     * persistir el resultado. La función está deliberadamente verbosa
     * para hacer evidente cualquier uso indebido en code review.
     */
    public function readDecryptedImapPassword(): string
    {
        return (string) $this->getAttribute('imap_password_encrypted');
    }

    public function setImapPassword(string $plain): void
    {
        $this->setAttribute('imap_password_encrypted', $plain);
    }
}
