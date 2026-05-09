<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    protected $model = InvoiceLine::class;

    public function definition(): array
    {
        $qty = 1;
        $unit = 100;

        return [
            'invoice_id' => Invoice::factory(),
            'description' => 'Honorarios profesionales',
            'quantity' => (string) $qty,
            'unit_price' => (string) $unit,
            'tax_rate' => '21.00',
            'withholding_rate' => '0.00',
            'line_total' => (string) ($qty * $unit),
        ];
    }
}
