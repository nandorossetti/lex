<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Un abogado que NO es responsable del caso no puede descargar documentos
 * del expediente: el endpoint debe devolver 403 y registrar
 * `document.access_denied` con metadata.role.
 *
 * Esto blinda CLAUDE.md sec. 10 + plan Fase 4 (DocumentPolicy delega en
 * CasePolicy::view, que filtra por responsable_user_id).
 */
class DocumentDownloadDeniedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
        Bus::fake();
    }

    public function test_abogado_no_responsable_obtiene_403_y_se_registra_access_denied(): void
    {
        // Caso con responsable A, doc subido por A.
        $abogadoA = User::factory()->create();
        $abogadoA->assignRole(UserRole::Abogado->value);

        $abogadoB = User::factory()->create();
        $abogadoB->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogadoA->id,
        ]);

        $this->actingAs($abogadoA)
            ->post(route('documents.store', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
                'title' => 'Demanda',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        $document = Document::query()->where('case_id', $case->id)->latest('id')->firstOrFail();

        AuditLog::query()->where('action', AuditAction::DocumentAccessDenied->value)->delete();

        // Ahora B (no responsable) intenta descargar.
        $this->actingAs($abogadoB)
            ->get(route('documents.download', $document))
            ->assertForbidden();

        $log = AuditLog::query()
            ->where('action', AuditAction::DocumentAccessDenied->value)
            ->where('entity_id', $document->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'document.access_denied audit no registrado');
        self::assertSame($abogadoB->id, $log->user_id);
        self::assertSame(
            UserRole::Abogado->value,
            $log->metadata['role'] ?? null,
            'metadata.role debe registrarse para diagnosticar accesos denegados'
        );
    }
}
