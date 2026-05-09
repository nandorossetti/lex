<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\ProvisionStatus;
use App\Support\Concerns\Auditable;
use Database\Factories\ProvisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Provisión de fondos (CLAUDE.md sec. 7.13).
 *
 * Importes en decimal(12,2) — NUNCA float (ADR-0011). El cálculo del estado
 * (`solicitada → parcialmente_recibida → recibida`) lo lleva
 * `RecordProvisionReceipt` en función de `received_amount` vs
 * `requested_amount`.
 *
 * Auditoría:
 *  - `notes` se redacta en audit_logs (puede contener PII del cliente).
 *  - El monto y el estado SÍ se registran en cambios (`updated`) porque son
 *    operativos para forensics financieros.
 */
class Provision extends Model
{
    /** @use HasFactory<ProvisionFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'provisions';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'provision',
        'sensitive' => ['notes'],
        'created_log_keys' => ['status', 'payment_method'],
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'requested_at' => 'date',
            'received_at' => 'date',
            'status' => ProvisionStatus::class,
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

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
