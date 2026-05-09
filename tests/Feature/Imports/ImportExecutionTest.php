<?php

namespace Tests\Feature\Imports;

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
 * Tras `execute()`, cada fila válida produce un Client (+ LegalCase si la
 * plantilla es `clients_cases`) y queda enlazada via `created_entity_id`.
 *
 * Idempotencia: re-ejecutar el processor NO duplica entidades (firstOrCreate
 * por DNI y skip de filas ya executed).
 */
class ImportExecutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
    }

    public function test_execute_creates_client_and_case(): void
    {
        $import = $this->makeImport([
            ['MIG-001', '', 'Pérez Pérez', 'Marta', '12345678Z', 'Calle 1', '600', 'mar@example.com', 'Reclamación cantidad', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);
        app(ImportProcessor::class)->execute($import);

        $this->assertSame(1, Client::count());
        $client = Client::first();
        $this->assertSame('12345678Z', $client->document_number);

        $this->assertSame(1, LegalCase::count());
        $case = LegalCase::first();
        $this->assertSame($client->id, $case->client_id);

        $row = ImportRow::where('import_id', $import->id)->first();
        $this->assertSame('executed', $row->status);
        $this->assertSame(LegalCase::class, $row->created_entity_type);
        $this->assertSame((int) $case->id, (int) $row->created_entity_id);

        $import->refresh();
        $this->assertSame('completed', $import->status);
    }

    public function test_execute_is_idempotent(): void
    {
        $import = $this->makeImport([
            ['MIG-IDEM', '', 'Apellido', 'Nombre', '88888881D', '', '', '', 'Asunto', '01/01/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);
        app(ImportProcessor::class)->execute($import);
        app(ImportProcessor::class)->execute($import);

        // Solo se crea una vez: idempotencia.
        $this->assertSame(1, Client::count());
        $this->assertSame(1, LegalCase::count());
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
