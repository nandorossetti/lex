<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\ProvisionStatus;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\Provision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Provision>
 */
class ProvisionFactory extends Factory
{
    protected $model = Provision::class;

    public function definition(): array
    {
        $requested = (string) $this->faker->randomFloat(2, 100, 5000);

        return [
            'case_id' => LegalCase::factory(),
            'client_id' => Client::factory(),
            'requested_amount' => $requested,
            'received_amount' => '0.00',
            'requested_at' => now()->subDays($this->faker->numberBetween(0, 30))->toDateString(),
            'received_at' => null,
            'concept' => 'Provisión inicial — '.$this->faker->words(3, true),
            'status' => ProvisionStatus::Solicitada->value,
            'payment_method' => null,
            'document_id' => null,
            'notes' => null,
            'created_by' => User::factory(),
        ];
    }

    public function received(?float $amount = null): self
    {
        return $this->state(function (array $attributes) use ($amount) {
            $req = (float) $attributes['requested_amount'];
            $rec = $amount ?? $req;

            return [
                'received_amount' => number_format($rec, 2, '.', ''),
                'received_at' => now()->toDateString(),
                'status' => $rec >= $req
                    ? ProvisionStatus::Recibida->value
                    : ProvisionStatus::ParcialmenteRecibida->value,
                'payment_method' => PaymentMethod::Transferencia->value,
            ];
        });
    }
}
