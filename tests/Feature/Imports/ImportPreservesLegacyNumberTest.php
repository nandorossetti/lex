<?php

namespace Tests\Feature\Imports;

use App\Models\Import;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Import\ImportProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ImportPreservesLegacyNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
    }

    public function test_legacy_number_kept_in_legal_case(): void
    {
        $import = $this->makeImport([
            ['EXP-2018-A0017', '', 'Apellidos', 'Nombre', '11111111H', '', '', '', 'Asunto migrado', '01/01/2018', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);
        app(ImportProcessor::class)->execute($import);

        $case = LegalCase::first();
        $this->assertNotNull($case);
        $this->assertSame('EXP-2018-A0017', $case->legacy_number);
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
