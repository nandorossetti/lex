<?php

namespace Tests\Feature\Communications;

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
 * Ramas de UpdateCommunicationRequest NO cubiertas por
 * CommunicationRequestValidationTest:
 *  - occurred_at posterior al cutoff (+5 min) → rechazo before_or_equal.
 *  - attachmentBoundaryRule: documento del MISMO caso pero el usuario no
 *    tiene permiso `view` sobre él (confidencialidad muy_confidencial sin
 *    cases.viewSensitive) → 'No tiene permiso para adjuntar este documento.'
 *  - occurred_at dentro del margen de 5 min → aceptado.
 */
class UpdateCommunicationRequestBranchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function abogadoResponsibleOf(LegalCase $case): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Abogado->value);
        $case->update(['responsible_user_id' => $u->id]);

        return $u;
    }

    private function caseWithComm(User $owner): array
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);
        // El abogado debe ser responsable para poder ver el caso + update com.
        $case->update(['responsible_user_id' => $owner->id]);
        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $owner->id,
            'occurred_at' => now()->subHour(),
        ]);

        return [$case, $com];
    }

    public function test_occurred_at_in_far_future_is_rejected(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        [$case, $com] = $this->caseWithComm($abogado);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com), [
                'occurred_at' => now()->addDays(2)->toIso8601String(),
            ])
            ->assertSessionHasErrors('occurred_at');
    }

    public function test_occurred_at_within_five_minute_grace_is_accepted(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        [$case, $com] = $this->caseWithComm($abogado);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com), [
                'occurred_at' => now()->addMinutes(3)->toIso8601String(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_attachment_in_same_case_but_unviewable_is_rejected(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        [$case, $com] = $this->caseWithComm($abogado);

        // Documento del MISMO caso pero muy_confidencial: el abogado no tiene
        // cases.viewSensitive → DocumentPolicy::view falla → la regla de
        // frontera devuelve el fallo de permiso.
        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com), [
                'attachments' => [$doc->id],
            ])
            ->assertSessionHasErrors('attachments.0');
    }

    public function test_attachment_viewable_same_case_is_accepted(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);
        [$case, $com] = $this->caseWithComm($abogado);

        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com), [
                'attachments' => [$doc->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }
}
