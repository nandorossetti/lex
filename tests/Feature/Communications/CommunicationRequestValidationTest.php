<?php

namespace Tests\Feature\Communications;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Communication;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Validación de los Form Requests de comunicaciones (Fase 5):
 *  - StoreCommunicationRequest: required, enums, visibilidad, frontera de
 *    contact_id (mismo cliente) y attachments (mismo caso + view).
 *  - UpdateCommunicationRequest: patch parcial, enums opcionales, frontera de
 *    attachments cross-case.
 */
class CommunicationRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Admin->value);

        return $u;
    }

    private function caseFor(?Client $client = null): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => ($client ?? Client::factory()->create())->id,
        ]);
    }

    public function test_rejects_invalid_enum_values(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => 'no_existe',
                'direction' => 'lateral',
                'occurred_at' => now()->subHour()->toIso8601String(),
                'visibility' => 'publica_total',
            ])
            ->assertSessionHasErrors(['type', 'direction', 'visibility']);

        $this->assertSame(0, Communication::query()->count());
    }

    public function test_accepts_valid_visibility(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Reunion->value,
                'direction' => CommunicationDirection::Interna->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'visibility' => CommunicationVisibility::Confidencial->value,
            ])
            ->assertRedirect();

        $this->assertSame(
            CommunicationVisibility::Confidencial,
            Communication::query()->first()->visibility,
        );
    }

    public function test_subject_max_length_enforced(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Entrante->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'subject' => str_repeat('x', 256),
            ])
            ->assertSessionHasErrors('subject');
    }

    public function test_contact_id_must_belong_to_case_client(): void
    {
        $admin = $this->admin();
        $clientA = Client::factory()->create();
        $caseA = $this->caseFor($clientA);

        // Contacto de OTRO cliente: debe rechazarse.
        $foreignContact = ClientContact::factory()->create([
            'client_id' => Client::factory()->create()->id,
        ]);

        $this->actingAs($admin)
            ->post(route('communications.store', $caseA), [
                'type' => CommunicationType::Llamada->value,
                'direction' => CommunicationDirection::Saliente->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'contact_id' => $foreignContact->id,
            ])
            ->assertSessionHasErrors('contact_id');

        $this->assertSame(0, Communication::query()->count());
    }

    public function test_contact_id_of_same_client_is_accepted(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $case = $this->caseFor($client);
        $contact = ClientContact::factory()->create(['client_id' => $client->id]);

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Llamada->value,
                'direction' => CommunicationDirection::Saliente->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'contact_id' => $contact->id,
            ])
            ->assertRedirect();

        $this->assertSame((int) $contact->id, (int) Communication::query()->first()->contact_id);
    }

    public function test_attachment_must_belong_to_same_case(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();
        $otherCase = $this->caseFor();

        $foreignDoc = Document::factory()->create(['case_id' => $otherCase->id]);

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Entrante->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'attachments' => [$foreignDoc->id],
            ])
            ->assertSessionHasErrors('attachments.0');

        $this->assertSame(0, Communication::query()->count());
    }

    public function test_nonexistent_attachment_rejected(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();

        $this->actingAs($admin)
            ->post(route('communications.store', $case), [
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Entrante->value,
                'occurred_at' => now()->subHour()->toIso8601String(),
                'attachments' => [999999],
            ])
            ->assertSessionHasErrors('attachments.0');
    }

    public function test_update_request_is_partial_patch(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();
        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
            'occurred_at' => now()->subHour(),
        ]);

        // Solo cambia el subject; sin type/direction (sometimes).
        $this->actingAs($admin)
            ->put(route('communications.update', $com), [
                'subject' => 'Asunto actualizado',
            ])
            ->assertRedirect();

        $this->assertSame('Asunto actualizado', $com->fresh()->subject);
    }

    public function test_update_rejects_invalid_enum_when_present(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();
        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('communications.update', $com), [
                'visibility' => 'no_valida',
            ])
            ->assertSessionHasErrors('visibility');
    }

    public function test_update_rejects_cross_case_attachment(): void
    {
        $admin = $this->admin();
        $case = $this->caseFor();
        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
        ]);
        $foreignDoc = Document::factory()->create(['case_id' => $this->caseFor()->id]);

        $this->actingAs($admin)
            ->put(route('communications.update', $com), [
                'attachments' => [$foreignDoc->id],
            ])
            ->assertSessionHasErrors('attachments.0');
    }
}
