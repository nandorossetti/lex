<?php

namespace Tests\Unit\Policies;

use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Policies\CommunicationPolicy;

class CommunicationPolicyTest extends PolicyTestCase
{
    private CommunicationPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new CommunicationPolicy;
    }

    public function test_view_requires_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        $own = Communication::factory()->create([
            'case_id' => $ownCase->id,
            'user_id' => $abogado->id,
            'visibility' => CommunicationVisibility::Interna->value,
        ]);
        $foreign = Communication::factory()->create([
            'case_id' => $foreignCase->id,
            'visibility' => CommunicationVisibility::Interna->value,
        ]);

        self::assertTrue($this->policy->view($abogado, $own));
        self::assertFalse($this->policy->view($abogado, $foreign));
    }

    public function test_confidential_communication_visible_only_to_creator_or_direccion(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $direccion = $this->userWithRole(UserRole::Direccion->value);

        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $comm = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'visibility' => CommunicationVisibility::Confidencial->value,
        ]);

        self::assertTrue($this->policy->view($abogado, $comm), 'creador ve la confidencial');
        self::assertTrue($this->policy->view($direccion, $comm), 'direccion ve la confidencial');

        // 'other' es responsable? no. Le damos acceso al caso para aislar la
        // regla de confidencialidad: lo hacemos responsable también NO se puede
        // (un caso tiene un responsable). En su lugar comprobamos que sin ser
        // creador ni direccion, aunque tuviera acceso al caso, no la ve.
        $caseShared = LegalCase::factory()->create(['responsible_user_id' => $other->id]);
        $commShared = Communication::factory()->create([
            'case_id' => $caseShared->id,
            'user_id' => $abogado->id, // creada por otro
            'visibility' => CommunicationVisibility::Confidencial->value,
        ]);
        self::assertFalse(
            $this->policy->view($other, $commShared),
            'no creador / no direccion no ve confidencial pese a ver el caso'
        );
    }

    public function test_view_false_when_communication_has_no_case(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $comm = Communication::factory()->make(['case_id' => null]);

        self::assertFalse($this->policy->view($abogado, $comm));
    }

    public function test_create_requires_permission_and_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->policy->create($abogado, $ownCase));
        self::assertFalse($this->policy->create($abogado, $foreignCase));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->create($soloLectura, $ownCase));
    }

    public function test_update_within_edit_window_for_creator(): void
    {
        config()->set('lex.communications.edit_window_hours', 24);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);

        $fresh = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'created_at' => now()->subHour(),
        ]);
        self::assertTrue($this->policy->update($abogado, $fresh));

        $old = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'created_at' => now()->subHours(48),
        ]);
        self::assertFalse($this->policy->update($abogado, $old), 'fuera de ventana');
    }

    public function test_update_blocked_for_non_creator_non_direccion(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $otherUser = $this->userWithRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $comm = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $otherUser->id, // otro usuario, no el creador
            'created_at' => now(),
        ]);

        self::assertFalse($this->policy->update($abogado, $comm));
    }

    public function test_direccion_can_always_update(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $someoneElse = $this->userWithRole(UserRole::Abogado->value);
        $case = LegalCase::factory()->create();
        $comm = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $someoneElse->id,
            'created_at' => now()->subYears(2),
        ]);

        self::assertTrue($this->policy->update($direccion, $comm));
    }

    public function test_update_requires_permission(): void
    {
        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        $comm = Communication::factory()->create();

        self::assertFalse($this->policy->update($soloLectura, $comm));
    }

    public function test_delete_requires_communications_delete_and_case_access(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create();
        $comm = Communication::factory()->create(['case_id' => $case->id]);

        self::assertTrue($this->policy->delete($direccion, $comm));
        // abogado no tiene communications.delete.
        self::assertFalse($this->policy->delete($abogado, $comm));
    }
}
