<?php

namespace Tests\Feature\Imports;

use App\Enums\UserRole;
use App\Models\Import;
use App\Models\User;
use App\Services\Import\ImportProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ImportUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local_private');
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Admin->value);

        return $u;
    }

    public function test_admin_can_upload_csv(): void
    {
        $admin = $this->admin();

        $csv = $this->buildCsv([
            ['MIG-001', 'Marta Pérez', 'Pérez', 'Marta', '12345678Z', 'Calle 1', '600', 'mar@example.com', 'Asunto demo', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        $file = UploadedFile::fake()->createWithContent('migracion.csv', $csv);

        $response = $this->actingAs($admin)
            ->post(route('imports.store'), [
                'type' => 'clients_cases',
                'file' => $file,
            ]);

        $response->assertRedirect();

        $this->assertSame(1, Import::count());
        $import = Import::first();
        $this->assertSame('migracion.csv', $import->filename);
        $this->assertSame('clients_cases', $import->type);
    }

    public function test_non_admin_blocked_from_upload(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $file = UploadedFile::fake()->createWithContent('a.csv', 'a,b\n1,2');

        $this->actingAs($abogado)
            ->post(route('imports.store'), [
                'type' => 'clients_cases',
                'file' => $file,
            ])
            ->assertForbidden();
    }

    public function test_invalid_type_returns_validation_error(): void
    {
        $admin = $this->admin();
        $file = UploadedFile::fake()->createWithContent('a.csv', 'a,b\n1,2');

        $this->actingAs($admin)
            ->post(route('imports.store'), [
                'type' => 'invalid_type',
                'file' => $file,
            ])
            ->assertSessionHasErrors('type');
    }

    public function test_missing_file_returns_validation_error(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('imports.store'), [
                'type' => 'clients_cases',
            ])
            ->assertSessionHasErrors('file');
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function buildCsv(array $rows): string
    {
        $header = implode(';', ImportProcessor::REQUIRED_HEADERS);
        $lines = [$header];
        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }

        return implode("\n", $lines)."\n";
    }
}
