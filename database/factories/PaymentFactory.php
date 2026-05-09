<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'case_id' => LegalCase::factory(),
            'client_id' => Client::factory(),
            'invoice_id' => null,
            'amount' => (string) $this->faker->randomFloat(2, 50, 3000),
            'paid_at' => now()->toDateString(),
            'concept' => 'Pago factura',
            'payment_method' => PaymentMethod::Transferencia->value,
            'payer_name' => null,
            'received_by' => null,
            'document_id' => null,
            'notes' => null,
            'created_by' => User::factory(),
        ];
    }
}
