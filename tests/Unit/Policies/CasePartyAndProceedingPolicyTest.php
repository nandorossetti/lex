<?php

namespace Tests\Unit\Policies;

use App\Enums\PartyRole;
use App\Enums\UserRole;
use App\Models\CaseParty;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Policies\CasePartyPolicy;
use App\Policies\CasePolicy;
use App\Policies\ProceedingPolicy;

/**
 * CasePartyPolicy y ProceedingPolicy delegan en CasePolicy:
 *  - viewAny → CasePolicy::view
 *  - create  → CasePolicy::update
 *  - update/delete → CasePolicy::update sobre el caso (incluso trashed)
 */
class CasePartyAndProceedingPolicyTest extends PolicyTestCase
{
    private CasePartyPolicy $partyPolicy;

    private ProceedingPolicy $proceedingPolicy;

    protected function setUp(): void
    {
        parent::setUp();
        $casePolicy = new CasePolicy;
        $this->partyPolicy = new CasePartyPolicy($casePolicy);
        $this->proceedingPolicy = new ProceedingPolicy($casePolicy);
    }

    private function party(LegalCase $case): CaseParty
    {
        return CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Demandado->value,
            'name' => 'Contrario',
        ]);
    }

    private function proceeding(LegalCase $case): Proceeding
    {
        return Proceeding::query()->create([
            'case_id' => $case->id,
            'procedure_type' => 'Procedimiento Ordinario',
        ]);
    }

    public function test_case_party_viewany_follows_case_view(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->partyPolicy->viewAny($abogado, $ownCase));
        self::assertFalse($this->partyPolicy->viewAny($abogado, $foreignCase));
    }

    public function test_case_party_create_follows_case_update(): void
    {
        $administrativo = $this->userWithRole(UserRole::Administrativo->value);
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);
        $case = LegalCase::factory()->create();

        // administrativo tiene cases.update.
        self::assertTrue($this->partyPolicy->create($administrativo, $case));
        // contabilidad no tiene cases.update.
        self::assertFalse($this->partyPolicy->create($contabilidad, $case));
    }

    public function test_case_party_update_and_delete_follow_case_update_with_trashed(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $party = $this->party($ownCase);

        self::assertTrue($this->partyPolicy->update($abogado, $party));
        self::assertTrue($this->partyPolicy->delete($abogado, $party));

        // Caso eliminado (soft delete): la policy lo recupera con withTrashed.
        $ownCase->delete();
        self::assertTrue($this->partyPolicy->update($abogado, $party->fresh()));

        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);
        $foreignParty = $this->party($foreignCase);
        self::assertFalse($this->partyPolicy->update($abogado, $foreignParty));
    }

    public function test_proceeding_policy_delegates_to_case_policy(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->proceedingPolicy->viewAny($abogado, $ownCase));
        self::assertFalse($this->proceedingPolicy->viewAny($abogado, $foreignCase));

        self::assertTrue($this->proceedingPolicy->create($abogado, $ownCase));
        self::assertFalse($this->proceedingPolicy->create($abogado, $foreignCase));

        $proceeding = $this->proceeding($ownCase);
        self::assertTrue($this->proceedingPolicy->update($abogado, $proceeding));
        self::assertTrue($this->proceedingPolicy->delete($abogado, $proceeding));

        $foreignProceeding = $this->proceeding($foreignCase);
        self::assertFalse($this->proceedingPolicy->update($abogado, $foreignProceeding));
        self::assertFalse($this->proceedingPolicy->delete($abogado, $foreignProceeding));
    }
}
