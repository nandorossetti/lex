<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Support\Concerns\Auditable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pago recibido del cliente (CLAUDE.md sec. 7.14).
 *
 * Importes en decimal(12,2). Si el pago se vincula a una factura
 * (`invoice_id`), `StorePaymentRequest` valida que la suma de pagos no
 * exceda `invoices.total_amount` y que la factura no esté anulada.
 *
 * Auditoría:
 *  - `notes` y `payer_name` se redactan (PII del pagador).
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'payments';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'payment',
        'sensitive' => ['notes', 'payer_name'],
        'created_log_keys' => ['payment_method'],
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'date',
            'payment_method' => PaymentMethod::class,
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
