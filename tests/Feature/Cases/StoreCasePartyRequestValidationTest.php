<?php

namespace Tests\Feature\Cases;

use App\Enums\PartyRole;
use App\Enums\UserRole;
use App\Models\CaseParty;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Reglas de App\Http\Requests\CaseParties\StoreCasePartyRequest:
 *  - única parte 'cliente' por expediente (uniqueClienteRule).
 *  - represented_party_id debe pertenecer al mismo expediente (sameCaseRule).
 *  - validaciones básicas y autorización.
 */
class StoreCasePartyRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function abogadoOwning(?LegalCase &$case = null): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create(['responsible_user_id' => $user->id]);

        return $user;
    }

    public function test_can_store_first_cliente_party(): void
    {
        $user = $this->abogadoOwning($case);

        $this->actingAs($user)
            ->post(route('case-parties.store', $case), [
                'party_type' => PartyRole::Cliente->value,
                'name' => 'Cliente Principal',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('case_parties', [
            'case_id' => $case->id,
            'party_type' => PartyRole::Cliente->value,
        ]);
    }

    public function test_second_cliente_party_is_rejected(): void
    {
        $user = $this->abogadoOwning($case);

        CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Cliente->value,
            'name' => 'Primero',
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('case-parties.store', $case), [
                'party_type' => PartyRole::Cliente->value,
                'name' => 'Segundo cliente',
            ])
            ->assertSessionHasErrors('party_type');
    }

    public function test_represented_party_must_belong_to_same_case(): void
    {
        $user = $this->abogadoOwning($case);

        $otherCase = LegalCase::factory()->create(['responsible_user_id' => $user->id]);
        $foreignParty = CaseParty::query()->create([
            'case_id' => $otherCase->id,
            'party_type' => PartyRole::Cliente->value,
            'name' => 'De otro expediente',
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('case-parties.store', $case), [
                'party_type' => PartyRole::ProcuradorPropio->value,
                'name' => 'Procurador',
                'represented_party_id' => $foreignParty->id,
            ])
            ->assertSessionHasErrors('represented_party_id');
    }

    public function test_represented_party_in_same_case_is_accepted(): void
    {
        $user = $this->abogadoOwning($case);

        $cliente = CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Cliente->value,
            'name' => 'Cliente',
        ]);

        $this->actingAs($user)
            ->post(route('case-parties.store', $case), [
                'party_type' => PartyRole::ProcuradorPropio->value,
                'name' => 'Procurador propio',
                'represented_party_id' => $cliente->id,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_invalid_party_type_and_email_are_rejected(): void
    {
        $user = $this->abogadoOwning($case);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('case-parties.store', $case), [
                'party_type' => 'inexistente',
                'name' => '',
                'email' => 'no-es-email',
            ])
            ->assertSessionHasErrors(['party_type', 'name', 'email']);
    }

    public function test_authorization_denied_for_non_owning_abogado(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create(['responsible_user_id' => $owner->id]);

        $intruder = User::factory()->create();
        $intruder->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruder)
            ->post(route('case-parties.store', $case), [
                'party_type' => PartyRole::Demandado->value,
                'name' => 'Intruso',
            ])
            ->assertForbidden();
    }
}
