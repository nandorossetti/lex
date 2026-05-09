<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
use App\Models\Client;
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
 * Matriz de autorización para POST /expedientes/{case}/documentos
 * (CLAUDE.md sec. 10 + plan Fase 4).
 *
 *   role               | upload? | restricciones
 *   admin              | sí      | en cualquier caso
 *   direccion          | sí      | en cualquier caso
 *   abogado            | sí      | solo si responsable_user_id == auth.id
 *   administrativo     | sí      | en cualquier caso (acceso global a casos)
 *   contabilidad       | sí*     | SOLO document_type ∈ {factura, justificante_pago}
 *   colaborador_externo| sí      | solo si responsable_user_id == auth.id
 *   solo_lectura       | NO      | siempre 403
 *
 * El test no escribe a disco real: usa `Storage::fake('local_private')`.
 * Tampoco encola análisis de IA: usa `Bus::fake()`.
 */
class DocumentUploadAuthorizationTest extends TestCase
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

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function caseFor(?User $responsible = null): LegalCase
    {
        $client = Client::factory()->create();

        return LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $responsible?->id,
            'confidentiality_level' => 'normal',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(string $documentType = 'demanda', ?UploadedFile $file = null): array
    {
        return [
            'file' => $file ?? UploadedFile::fake()->create('demanda.pdf', 100, 'application/pdf'),
            'title' => 'Demanda de prueba',
            'document_type' => $documentType,
        ];
    }

    public function test_admin_can_upload_in_any_case(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor(); // sin responsable

        $this->actingAs($admin)
            ->post(route('documents.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_direccion_can_upload_in_any_case(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $case = $this->caseFor();

        $this->actingAs($direccion)
            ->post(route('documents.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_abogado_responsible_can_upload(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $this->actingAs($abogado)
            ->post(route('documents.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_abogado_not_responsible_cannot_upload(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($other);

        $this->actingAs($abogado)
            ->post(route('documents.store', $case), $this->payload())
            ->assertForbidden();
    }

    public function test_administrativo_can_upload(): void
    {
        $admin = $this->userWithRole(UserRole::Administrativo->value);
        $case = $this->caseFor();

        $this->actingAs($admin)
            ->post(route('documents.store', $case), $this->payload())
            ->assertRedirect();
    }

    public function test_contabilidad_can_upload_factura_or_justificante_pago(): void
    {
        $cont = $this->userWithRole(UserRole::Contabilidad->value);
        $case = $this->caseFor();

        $this->actingAs($cont)
            ->post(route('documents.store', $case), $this->payload('factura'))
            ->assertRedirect();

        $this->actingAs($cont)
            ->post(route('documents.store', $case), $this->payload('justificante_pago'))
            ->assertRedirect();
    }

    public function test_contabilidad_cannot_upload_other_document_types(): void
    {
        $cont = $this->userWithRole(UserRole::Contabilidad->value);
        $case = $this->caseFor();

        $response = $this->actingAs($cont)
            ->post(route('documents.store', $case), $this->payload('demanda'));

        // Backend puede rechazarlo en validación (422) o en autorización (403).
        // Cualquiera de las dos respuestas cumple la restricción.
        self::assertContains(
            $response->status(),
            [403, 422],
            "Contabilidad NO debe poder subir document_type='demanda' (esperado 403 o 422, obtenido {$response->status()})"
        );
    }

    public function test_colaborador_externo_can_upload_only_in_assigned_case(): void
    {
        $colab = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $caseSuyo = $this->caseFor($colab);

        $this->actingAs($colab)
            ->post(route('documents.store', $caseSuyo), $this->payload())
            ->assertRedirect();
    }

    public function test_colaborador_externo_cannot_upload_in_other_case(): void
    {
        $colab = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $caseAjeno = $this->caseFor($abogado);

        $this->actingAs($colab)
            ->post(route('documents.store', $caseAjeno), $this->payload())
            ->assertForbidden();
    }

    public function test_solo_lectura_cannot_upload(): void
    {
        $sl = $this->userWithRole(UserRole::SoloLectura->value);
        $case = $this->caseFor($sl); // ni siquiera siendo responsable

        $this->actingAs($sl)
            ->post(route('documents.store', $case), $this->payload())
            ->assertForbidden();
    }
}
