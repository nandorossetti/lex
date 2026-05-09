<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\CreateCase;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Generación de `cases.number` con formato `YYYY-NNNN` y secuencia
 * transaccional (`case_number_sequences`). ADR-0009.
 */
class CaseNumberGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        return $admin;
    }

    /**
     * Datos mínimos válidos para crear un caso vía Action o controller.
     *
     * @return array<string, mixed>
     */
    private function payload(Client $client, string $title = 'Caso nuevo'): array
    {
        return [
            'client_id' => $client->id,
            'title' => $title,
            'legal_area' => 'civil',
            'opened_at' => now()->toDateString(),
        ];
    }

    public function test_first_case_of_year_gets_format_yyyy_0001(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();

        /** @var CreateCase $action */
        $action = app(CreateCase::class);
        $case = $action($this->payload($client, 'Primer caso del año'), $admin);

        $year = (int) now()->format('Y');
        self::assertSame(sprintf('%d-0001', $year), $case->number);
    }

    public function test_three_consecutive_cases_get_correlative_padded_numbers(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();

        /** @var CreateCase $action */
        $action = app(CreateCase::class);

        $a = $action($this->payload($client, 'A'), $admin);
        $b = $action($this->payload($client, 'B'), $admin);
        $c = $action($this->payload($client, 'C'), $admin);

        $year = (int) now()->format('Y');
        self::assertSame(sprintf('%d-0001', $year), $a->number);
        self::assertSame(sprintf('%d-0002', $year), $b->number);
        self::assertSame(sprintf('%d-0003', $year), $c->number);
    }

    public function test_concurrent_creation_does_not_produce_duplicate_numbers(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();

        // Postgres: con SELECT ... FOR UPDATE en case_number_sequences,
        // dos transacciones simultáneas deben serializarse y no chocar.
        // Aquí simulamos disparando varias creaciones rapidísimo y
        // comprobamos UNIQUE constraint y secuencia consecutiva.
        /** @var CreateCase $action */
        $action = app(CreateCase::class);

        $created = [];
        for ($i = 0; $i < 10; $i++) {
            DB::transaction(function () use ($action, $client, $admin, &$created, $i) {
                $created[] = $action($this->payload($client, "C{$i}"), $admin);
            });
        }

        $numbers = collect($created)->pluck('number')->all();
        self::assertCount(10, $numbers);
        self::assertCount(10, array_unique($numbers), 'No debe haber numbers duplicados');

        $year = (int) now()->format('Y');
        // Deben formar la secuencia 0001..0010 (no necesariamente en este
        // orden si hubiera concurrencia real, pero sí ese conjunto).
        sort($numbers);
        $expected = array_map(
            fn (int $n) => sprintf('%d-%04d', $year, $n),
            range(1, 10),
        );
        self::assertSame($expected, $numbers);
    }

    public function test_year_change_starts_from_0001_ignoring_old_year_sequence(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();

        // Pre-popular secuencia de año pasado con last_value alto:
        DB::table('case_number_sequences')->insert([
            'year' => 2025,
            'last_value' => 999,
        ]);

        /** @var CreateCase $action */
        $action = app(CreateCase::class);
        $case = $action($this->payload($client, 'Primer caso de este año'), $admin);

        $year = (int) now()->format('Y');
        self::assertSame(
            sprintf('%d-0001', $year),
            $case->number,
            'Cambio de año debe arrancar la secuencia desde 0001'
        );

        // La fila de 2025 sigue intacta.
        self::assertSame(
            999,
            (int) DB::table('case_number_sequences')->where('year', 2025)->value('last_value'),
            'last_value de 2025 debe permanecer'
        );
    }
}
