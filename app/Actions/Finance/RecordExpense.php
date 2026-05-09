<?php

namespace App\Actions\Finance;

use App\Models\Expense;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Money;

/**
 * Registra un gasto imputado al expediente (Fase 7).
 */
class RecordExpense
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, User $user): Expense
    {
        return Expense::query()->create([
            'case_id' => $case->getKey(),
            'amount' => Money::normalize((string) ($payload['amount'] ?? '0')),
            'expense_type' => $payload['expense_type'],
            'expense_date' => $payload['expense_date'] ?? now()->toDateString(),
            'concept' => $payload['concept'],
            'paid_to' => $payload['paid_to'] ?? null,
            'document_id' => $payload['document_id'] ?? null,
            'notes' => $payload['notes'] ?? null,
            'created_by' => $user->getKey(),
        ]);
    }
}
