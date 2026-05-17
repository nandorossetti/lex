<?php

namespace Tests\Feature\Imports;

use App\Models\Client;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\User;
use App\Services\Import\ImportProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Validación de filas (CLAUDE.md sec. 16).
 *
 * Tras `validate()`, cada fila queda en `valid` o `invalid` con sus errores.
 * Los duplicados contra BD se reportan como warning (`_warning_duplicate`).
 */
class ImportValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
    }

    public function test_valid_row_marked_valid(): void
    {
        $import = $this->makeImport([
            ['MIG-001', '', 'Pérez Pérez', 'Marta', '12345678Z', 'Calle Demo 1', '600', 'mar@example.com', 'Asunto demo', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);

        $row = ImportRow::where('import_id', $import->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('valid', $row->status);
        $this->assertNull($row->errors);

        $import->refresh();
        $this->assertSame(1, $import->total_rows);
        $this->assertSame(1, $import->valid_rows);
        $this->assertSame(0, $import->error_rows);
        $this->assertSame('validated', $import->status);
    }

    public function test_invalid_dni_marked_invalid_with_specific_error(): void
    {
        $import = $this->makeImport([
            ['MIG-002', '', 'García', 'Juan', 'NO-ES-DNI', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);

        $row = ImportRow::where('import_id', $import->id)->first();
        $this->assertSame('invalid', $row->status);
        $this->assertArrayHasKey('dni_nif', $row->errors);
    }

    public function test_missing_name_marked_invalid(): void
    {
        $import = $this->makeImport([
            ['MIG-003', '', '', '', '12345678Z', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);

        $row = ImportRow::where('import_id', $import->id)->first();
        $this->assertSame('invalid', $row->status);
        $this->assertArrayHasKey('cliente', $row->errors);
    }

    public function test_duplicate_dni_in_db_flagged_with_warning(): void
    {
        // Pre-existente en BD.
        Client::factory()->withDocument('dni', '99999990K')->create();

        $import = $this->makeImport([
            ['MIG-004', '', 'Pérez', 'Marta', '99999990K', '', '', 'mar@example.com', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);

        $row = ImportRow::where('import_id', $import->id)->first();
        // El duplicado es un AVISO no bloqueante: se conserva en `errors`
        // para que el operador lo revise, pero la fila sigue siendo válida
        // y se materializa (un segundo expediente del mismo cliente es
        // legítimo). Ningún error duro presente.
        $this->assertArrayHasKey('_warning_duplicate', $row->errors);
        $this->assertSame('valid', $row->status);
        $this->assertNotNull($row->normalized_data);

        $import->refresh();
        $this->assertSame(1, $import->valid_rows);
        $this->assertSame(0, $import->error_rows);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeImport(array $rows): Import
    {
        $admin = User::factory()->create();

        $header = implode(';', ImportProcessor::REQUIRED_HEADERS);
        $lines = [$header];
        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }
        $csv = implode("\n", $lines)."\n";

        $relative = 'imports/test/'.uniqid('import_', true).'.csv';
        Storage::disk('local_private')->put($relative, $csv);

        return Import::create([
            'type' => 'clients_cases',
            'filename' => 'test.csv',
            'storage_disk' => 'local_private',
            'storage_path' => $relative,
            'status' => 'uploaded',
            'uploaded_by' => $admin->id,
        ]);
    }
}
