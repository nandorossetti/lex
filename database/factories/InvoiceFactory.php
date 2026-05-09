<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /** Counter atómico para no chocar con `invoices.invoice_number` UNIQUE. */
    private static int $counter = 0;

    public function definition(): array
    {
        self::$counter++;

        // Las facturas creadas vía factory parten en borrador SIN número
        // (el número se asigna al emitir, vía InvoiceNumberGenerator).
        return [
            'case_id' => null,
            'client_id' => Client::factory(),
            'invoice_number' => null,
            'issued_at' => null,
            'status' => InvoiceStatus::Borrador->value,
            'base_amount' => '100.00',
            'vat_amount' => '21.00',
            'withholding_amount' => '0.00',
            'total_amount' => '121.00',
            'pdf_document_id' => null,
            'notes' => null,
            'created_by' => User::factory(),
        ];
    }

    public function issued(): self
    {
        return $this->state(function () {
            self::$counter++;
            $year = (int) now()->format('Y');

            return [
                'invoice_number' => sprintf('FCT%d/%05d', $year, self::$counter),
                'issued_at' => now()->toDateString(),
                'status' => InvoiceStatus::Emitida->value,
            ];
        });
    }

    public function forCase(LegalCase $case): self
    {
        return $this->state(fn () => [
            'case_id' => $case->getKey(),
            'client_id' => $case->client_id,
        ]);
    }
}
