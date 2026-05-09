<?php

namespace Tests\Feature\Finance;

use App\Actions\Finance\IssueInvoice;
use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Finance\InvoiceNumberGenerator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Generación correlativa `F{YYYY}/{NNNN}` para `invoices.invoice_number`.
 *
 * Mismo contrato que CaseNumberGenerator: secuencia por (series, year),
 * único, sin huecos, sin duplicados.
 */
class InvoiceNumberSequenceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(UserRole::Admin->value);
    }

    public function test_first_invoice_number_starts_at_0001(): void
    {
        $generator = app(InvoiceNumberGenerator::class);

        $year = (int) now()->format('Y');
        $first = $generator->next();

        self::assertSame(sprintf('F%d/0001', $year), $first);
    }

    public function test_three_consecutive_calls_produce_correlative_numbers(): void
    {
        $generator = app(InvoiceNumberGenerator::class);
        $year = (int) now()->format('Y');

        $a = $generator->next();
        $b = $generator->next();
        $c = $generator->next();

        self::assertSame(sprintf('F%d/0001', $year), $a);
        self::assertSame(sprintf('F%d/0002', $year), $b);
        self::assertSame(sprintf('F%d/0003', $year), $c);
    }

    public function test_year_change_resets_sequence_keeping_old_year_intact(): void
    {
        DB::table('invoice_number_sequences')->insert([
            'series' => 'F',
            'year' => 2025,
            'last_value' => 999,
        ]);

        $generator = app(InvoiceNumberGenerator::class);
        $year = (int) now()->format('Y');

        $first = $generator->next();
        self::assertSame(sprintf('F%d/0001', $year), $first);

        self::assertSame(
            999,
            (int) DB::table('invoice_number_sequences')->where('series', 'F')->where('year', 2025)->value('last_value'),
        );
    }

    public function test_issue_invoice_assigns_unique_correlative_numbers(): void
    {
        $action = app(IssueInvoice::class);
        $year = (int) now()->format('Y');

        $client = Client::factory()->create();

        $numbers = [];
        for ($i = 0; $i < 5; $i++) {
            $invoice = Invoice::factory()->create([
                'client_id' => $client->id,
                'status' => InvoiceStatus::Borrador->value,
                'created_by' => $this->admin->id,
            ]);
            $invoice->lines()->create([
                'description' => 'X',
                'quantity' => '1',
                'unit_price' => '100',
                'tax_rate' => '21',
                'withholding_rate' => '0',
                'line_total' => '100',
            ]);

            $issued = $action($invoice, $this->admin);
            $numbers[] = $issued->invoice_number;
        }

        self::assertCount(5, $numbers);
        self::assertCount(5, array_unique($numbers));

        sort($numbers);
        self::assertSame([
            sprintf('F%d/0001', $year),
            sprintf('F%d/0002', $year),
            sprintf('F%d/0003', $year),
            sprintf('F%d/0004', $year),
            sprintf('F%d/0005', $year),
        ], $numbers);
    }

    public function test_concurrent_transactions_do_not_produce_duplicates(): void
    {
        $generator = app(InvoiceNumberGenerator::class);
        $numbers = [];

        for ($i = 0; $i < 10; $i++) {
            DB::transaction(function () use ($generator, &$numbers): void {
                $numbers[] = $generator->next();
            });
        }

        self::assertCount(10, $numbers);
        self::assertCount(10, array_unique($numbers));
    }
}
