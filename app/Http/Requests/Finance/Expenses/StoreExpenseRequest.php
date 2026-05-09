<?php

namespace App\Http\Requests\Finance\Expenses;

use App\Enums\ExpenseType;
use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de alta de gasto (Fase 7).
 */
class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('create', [Expense::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'expense_type' => ['required', Rule::in(ExpenseType::values())],
            'expense_date' => ['required', 'date'],
            'concept' => ['required', 'string', 'max:255'],
            'paid_to' => ['nullable', 'string', 'max:255'],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
