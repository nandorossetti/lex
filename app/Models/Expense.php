<?php

namespace App\Models;

use App\Enums\ExpenseType;
use App\Support\Concerns\Auditable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Gasto imputado al expediente (CLAUDE.md sec. 7.15).
 *
 * Importes decimal(12,2). El tipo categoriza el gasto para reportes y
 * exportaciones contables (Fase 8+).
 *
 * Auditoría:
 *  - `notes` se redacta. El tipo y la fecha sí se registran (operativos).
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'expenses';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'expense',
        'sensitive' => ['notes'],
        'created_log_keys' => ['expense_type'],
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'expense_type' => ExpenseType::class,
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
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
