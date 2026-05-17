<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ExecuteImportJob;
use App\Jobs\ValidateImportJob;
use App\Models\Client;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Import\ImportProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura del `handle()` de ValidateImportJob y ExecuteImportJob:
 *  - import inexistente → return temprano sin excepción.
 *  - validate marca filas válidas/ inválidas.
 *  - execute materializa solo filas válidas (las inválidas se ignoran).
 *  - cadena validate → execute con mezcla de filas correctas y con error.
 */
class ImportJobsHandleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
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

    public function test_validate_job_with_missing_import_is_noop(): void
    {
        // No debe lanzar excepción aunque el import no exista.
        (new ValidateImportJob(999999))->handle(app(ImportProcessor::class));

        self::assertSame(0, ImportRow::count());
    }

    public function test_execute_job_with_missing_import_is_noop(): void
    {
        (new ExecuteImportJob(999999))->handle(app(ImportProcessor::class));

        self::assertSame(0, Client::count());
    }

    public function test_validate_job_marks_rows(): void
    {
        $import = $this->makeImport([
            ['MIG-J1', '', 'Pérez', 'Marta', '12345678Z', 'Calle 1', '600', 'm@e.com', 'Asunto', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            ['MIG-J2', '', 'García', 'Juan', 'NO-DNI', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        (new ValidateImportJob($import->id))->handle(app(ImportProcessor::class));

        $import->refresh();
        self::assertSame(2, $import->total_rows);
        self::assertSame(1, $import->valid_rows);
        self::assertSame(1, $import->error_rows);
        self::assertSame('validated', $import->status);
    }

    public function test_execute_job_materializes_only_valid_rows(): void
    {
        $import = $this->makeImport([
            ['MIG-OK', '', 'Apellido', 'Nombre', '88888881D', '', '', '', 'Asunto', '01/01/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            ['MIG-BAD', '', '', '', 'NO-DNI', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        (new ValidateImportJob($import->id))->handle(app(ImportProcessor::class));
        (new ExecuteImportJob($import->id))->handle(app(ImportProcessor::class));

        // Solo la fila válida produce Client + LegalCase.
        self::assertSame(1, Client::count());
        self::assertSame(1, LegalCase::count());

        $bad = ImportRow::where('import_id', $import->id)
            ->where('status', 'invalid')
            ->first();
        self::assertNotNull($bad);
        self::assertNull($bad->created_entity_id);

        $import->refresh();
        self::assertSame('completed', $import->status);
    }
}
