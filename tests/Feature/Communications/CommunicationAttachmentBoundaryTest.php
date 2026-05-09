<?php

namespace Tests\Feature\Communications;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Frontera de adjuntos: las comunicaciones SOLO pueden adjuntar documentos
 * que pertenezcan al mismo caso y que el usuario pueda ver.
 *
 * Riesgo cubierto: si no se valida, un usuario podría enlazar un documento
 * de OTRO caso (incluso muy_confidencial) y filtrar metadata por inferencia.
 */
class CommunicationAttachmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    public function test_can_attach_document_belonging_to_same_case(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
        ]);

        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Saliente->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'subject' => 'Envío demanda',
                'attachments' => [$doc->id],
            ])
            ->assertRedirect();

        /** @var Communication $com */
        $com = Communication::query()->latest('id')->first();
        self::assertNotNull($com);
        self::assertCount(1, $com->attachments);
        self::assertSame($doc->id, $com->attachments->first()->id);
    }

    public function test_rejects_attachment_from_other_case(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $caseA = LegalCase::factory()->create(['client_id' => Client::factory()->create()->id]);
        $caseB = LegalCase::factory()->create(['client_id' => Client::factory()->create()->id]);

        // Documento del caso B (ajeno).
        $docFromB = Document::factory()->create([
            'case_id' => $caseB->id,
            'uploaded_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)
            ->post(route('communications.store', $caseA), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Saliente->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'attachments' => [$docFromB->id],
            ]);

        $response->assertSessionHasErrors('attachments.0');
        self::assertSame(0, Communication::query()->count());
    }

    public function test_rejects_attachment_user_cannot_view(): void
    {
        // Abogado responsable del caso, pero el documento es muy_confidencial
        // y el abogado NO tiene cases.viewSensitive.
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $admin = $this->userWithRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $abogado->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        // Documento subido como muy_confidencial: DocumentPolicy::view bloquea
        // al abogado al no tener cases.viewSensitive.
        $sensitiveDoc = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $response = $this->actingAs($abogado)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Saliente->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'attachments' => [$sensitiveDoc->id],
            ]);

        $response->assertSessionHasErrors('attachments.0');
        self::assertSame(0, Communication::query()->count());
    }
}
