<?php

namespace App\Models;

use App\Enums\EmailMessageStatus;
use Database\Factories\EmailMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailMessage extends Model
{
    /** @use HasFactory<EmailMessageFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'email_messages';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'to_addresses' => 'array',
            'cc_addresses' => 'array',
            'raw_headers' => 'array',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'linked_at' => 'datetime',
            'has_attachments' => 'boolean',
            'is_unread' => 'boolean',
            'attachments_count' => 'integer',
            'imap_uid' => 'integer',
            'uid_validity' => 'integer',
            'status' => EmailMessageStatus::class,
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'email_account_id');
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function communication(): BelongsTo
    {
        return $this->belongsTo(Communication::class);
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    /** @return HasMany<EmailAttachment> */
    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }
}
