<?php

namespace Database\Factories;

use App\Enums\ExpenseType;
use App\Models\Expense;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    public function definition(): array
    {
        return [
            'case_id' => LegalCase::factory(),
            'amount' => (string) $this->faker->randomFloat(2, 10, 1500),
            'expense_type' => ExpenseType::Suplidos->value,
            'expense_date' => now()->toDateString(),
            'concept' => 'Gasto operativo — '.$this->faker->words(3, true),
            'paid_to' => null,
            'document_id' => null,
            'notes' => null,
            'created_by' => User::factory(),
        ];
    }
}
