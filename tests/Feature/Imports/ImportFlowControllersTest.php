<?php

namespace Tests\Feature\Imports;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Jobs\ExecuteImportJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Import;
use App\Models\User;
use App\Services\Import\ImportProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Flujo de importación (Fase 9): index → show (preview con errores/duplicados)
 * → execute. Solo `settings.manage` (admin). Defensa en profundidad: el
 * controller revalida el permiso aunque el middleware ya lo asegura.
 */
class ImportFlowControllersTest extends TestCase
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

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeImport(array $rows, string $status = 'uploaded'): Import
    {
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
            'status' => $status,
            'uploaded_by' => $this->admin()->id,
        ]);
    }

    public function test_index_lists_imports_for_admin(): void
    {
        $admin = $this->admin();
        $this->makeImport([['MIG-1', '', 'A', 'B', '12345678Z', '', '', '', 'X', '01/01/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '']]);

        $this->actingAs($admin)
            ->get(route('imports.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('imports/index')
                ->has('imports', 1));
    }

    public function test_index_blocked_for_non_admin(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $this->actingAs($abogado)
            ->get(route('imports.index'))
            ->assertForbidden();
    }

    public function test_show_preview_exposes_valid_invalid_and_duplicate_rows(): void
    {
        $admin = $this->admin();

        // Duplicado preexistente por DNI.
        Client::factory()->create(['document_number' => '12345678Z']);

        $import = $this->makeImport([
            // válida
            ['MIG-OK', '', 'Pérez', 'Marta', '88888881D', '', '', '', 'Asunto', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            // inválida: sin DNI
            ['MIG-BAD', '', 'Sin', 'Doc', '', '', '', '', 'Asunto', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            // duplicada (warning) por DNI ya existente
            ['MIG-DUP', '', 'Otro', 'Cliente', '12345678Z', '', '', '', 'Asunto', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);

        app(ImportProcessor::class)->validate($import);
        $import->refresh();

        $this->assertSame('validated', $import->status);
        // NOTA: la fila duplicada (_warning_duplicate) también cuenta como
        // error_row y queda status='invalid' (ver hallazgo en el reporte).
        // Por tanto error_rows = 2 (MIG-BAD sin DNI + MIG-DUP duplicada).
        $this->assertSame(2, (int) $import->error_rows);
        $this->assertSame(1, (int) $import->valid_rows);

        $this->actingAs($admin)
            ->get(route('imports.show', $import))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('imports/show')
                ->where('import.error_rows', 2)
                ->has('rows', 3));
    }

    public function test_show_blocked_for_non_admin(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        $import = $this->makeImport([]);

        $this->actingAs($abogado)
            ->get(route('imports.show', $import))
            ->assertForbidden();
    }

    public function test_execute_rejects_unvalidated_import(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $import = $this->makeImport([], status: 'uploaded');

        $this->actingAs($admin)
            ->post(route('imports.execute', $import))
            ->assertRedirect();

        $this->assertSame(
            'La importación aún no está validada.',
            session('error'),
        );
        Queue::assertNothingPushed();
    }

    public function test_execute_dispatches_job_and_records_audit(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $import = $this->makeImport([
            ['MIG-OK', '', 'Pérez', 'Marta', '88888881D', '', '', '', 'Asunto', '01/02/2025', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]);
        app(ImportProcessor::class)->validate($import);

        $this->actingAs($admin)
            ->post(route('imports.execute', $import))
            ->assertRedirect(route('imports.show', $import));

        Queue::assertPushed(ExecuteImportJob::class, fn (ExecuteImportJob $j) => $j->importId === $import->id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::ImportExecuted->value,
        ]);
        $log = AuditLog::query()->where('action', AuditAction::ImportExecuted->value)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('test.csv', $log->metadata['filename'] ?? null);
    }

    public function test_execute_blocked_for_non_admin(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        $import = $this->makeImport([]);

        $this->actingAs($abogado)
            ->post(route('imports.execute', $import))
            ->assertForbidden();
    }
}
