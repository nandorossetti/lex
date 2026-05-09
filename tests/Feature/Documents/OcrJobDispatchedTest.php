<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Client;
use App\Models\DocumentVersion;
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
 * Cuando se sube un documento, se debe encolar `AnalyzeDocumentJob` con el
 * `document_version_id` de la versión recién creada (no se pasa el `Document`
 * porque la versión es lo que tiene contenido binario inmutable).
 */
class OcrJobDispatchedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
    }

    public function test_uploading_document_dispatches_analyze_document_job_with_version_id(): void
    {
        Bus::fake([AnalyzeDocumentJob::class]);

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('documents.store', $case), [
                'file' => UploadedFile::fake()->create('demanda.pdf', 30, 'application/pdf'),
                'title' => 'Demanda',
                'document_type' => 'demanda',
            ])
            ->assertRedirect();

        $version = DocumentVersion::query()->latest('id')->firstOrFail();

        Bus::assertDispatched(AnalyzeDocumentJob::class, function (AnalyzeDocumentJob $job) use ($version) {
            // Backend specialist: el Job debe exponer la versión analizada
            // bien como propiedad pública `documentVersionId` o vía un getter
            // equivalente. El test acepta cualquiera de las dos firmas.
            $reflection = new \ReflectionObject($job);

            if ($reflection->hasProperty('documentVersionId')) {
                $prop = $reflection->getProperty('documentVersionId');
                $prop->setAccessible(true);

                return (int) $prop->getValue($job) === (int) $version->id;
            }

            if ($reflection->hasMethod('documentVersionId')) {
                return (int) $job->documentVersionId() === (int) $version->id;
            }

            return false;
        });
    }
}
