<?php

namespace Tests\Feature\Cases;

use App\Enums\PartyRole;
use App\Enums\UserRole;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\Court;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Code-review Fase 3: cierra las 3 importantes de validación cruzada que
 * podrían filtrar PII entre expedientes o estados inconsistentes en BD.
 */
class CasePartiesAndProceedingsValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_represented_party_id_must_belong_to_same_case_on_store(): void
    {
        $admin = $this->actingAsAdmin();
        $client = Client::factory()->create();
        $caseA = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);
        $caseB = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);

        $partyOfB = CaseParty::create([
            'case_id' => $caseB->id,
            'party_type' => PartyRole::Demandante->value,
            'name' => 'Parte de otro caso',
        ]);

        $this->post(route('case-parties.store', $caseA), [
            'party_type' => PartyRole::ProcuradorPropio->value,
            'name' => 'Procurador',
            'represented_party_id' => $partyOfB->id,
        ])->assertSessionHasErrors('represented_party_id');
    }

    public function test_represented_party_id_must_belong_to_same_case_on_update(): void
    {
        $admin = $this->actingAsAdmin();
        $client = Client::factory()->create();
        $caseA = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);
        $caseB = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);

        $partyOfA = CaseParty::create([
            'case_id' => $caseA->id,
            'party_type' => PartyRole::ProcuradorPropio->value,
            'name' => 'Procurador A',
        ]);
        $partyOfB = CaseParty::create([
            'case_id' => $caseB->id,
            'party_type' => PartyRole::Demandante->value,
            'name' => 'Demandante B',
        ]);

        $this->put(route('case-parties.update', [$caseA, $partyOfA]), [
            'party_type' => PartyRole::ProcuradorPropio->value,
            'name' => 'Procurador A',
            'represented_party_id' => $partyOfB->id,
        ])->assertSessionHasErrors('represented_party_id');
    }

    public function test_changing_party_type_to_cliente_when_one_exists_returns_validation_error_not_500(): void
    {
        $admin = $this->actingAsAdmin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);

        CaseParty::create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Cliente->value,
            'name' => 'Cliente principal',
        ]);

        $other = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Demandante->value,
            'name' => 'Demandante',
        ]);

        $this->put(route('case-parties.update', [$case, $other]), [
            'party_type' => PartyRole::Cliente->value,
            'name' => 'Demandante',
        ])->assertSessionHasErrors('party_type');

        $other->refresh();
        self::assertSame(PartyRole::Demandante, $other->party_type);
    }

    public function test_partial_update_proceeding_with_judgment_date_before_persisted_trial_date_is_rejected(): void
    {
        $admin = $this->actingAsAdmin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);
        $court = Court::factory()->create();

        $proceeding = Proceeding::create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'admission_date' => '2026-01-10',
            'trial_date' => '2026-03-10',
        ]);

        $this->put(route('proceedings.update', $proceeding), [
            'judgment_date' => '2026-02-01', // ANTES de la trial_date persistida.
        ])->assertSessionHasErrors('judgment_date');
    }

    public function test_partial_update_proceeding_with_only_judgment_date_after_trial_date_passes(): void
    {
        $admin = $this->actingAsAdmin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id, 'responsible_user_id' => $admin->id]);
        $court = Court::factory()->create();

        $proceeding = Proceeding::create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'admission_date' => '2026-01-10',
            'trial_date' => '2026-03-10',
        ]);

        $this->put(route('proceedings.update', $proceeding), [
            'judgment_date' => '2026-04-15',
        ])->assertSessionDoesntHaveErrors();
    }
}
