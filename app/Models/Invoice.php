<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Support\Concerns\Auditable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Factura básica (CLAUDE.md sec. 7.16).
 *
 * Cabecera con `invoice_number` UNIQUE, asignado SOLO al emitir
 * (transición `borrador → emitida`). Los importes (base/iva/withholding/
 * total) se calculan por `InvoiceTotalsCalculator` con bcmath escala 4 y se
 * persisten redondeados a 2.
 *
 * Auditoría:
 *  - `notes` redactado. status/totales sí se registran.
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'invoices';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'invoice',
        'sensitive' => ['notes'],
        'created_log_keys' => ['status'],
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'status' => InvoiceStatus::class,
            'base_amount' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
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

    /** @return HasMany<InvoiceLine> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** @return HasMany<Payment> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function pdf(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'pdf_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
