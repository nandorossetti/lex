<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\LegalCase;
use App\Policies\EventPolicy;

class EventPolicyTest extends PolicyTestCase
{
    private EventPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new EventPolicy;
    }

    public function test_viewany_requires_events_view(): void
    {
        self::assertTrue($this->policy->viewAny($this->userWithRole(UserRole::Abogado->value)));
        self::assertFalse($this->policy->viewAny($this->userWithRole(UserRole::ColaboradorExterno->value)));
    }

    public function test_view_event_with_case_delegates_to_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        $own = Event::factory()->create(['case_id' => $ownCase->id]);
        $foreign = Event::factory()->create(['case_id' => $foreignCase->id]);

        self::assertTrue($this->policy->view($abogado, $own));
        self::assertFalse($this->policy->view($abogado, $foreign));
    }

    public function test_view_event_with_missing_case_returns_false(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->make(['case_id' => 999999]);

        self::assertFalse($this->policy->view($abogado, $event));
    }

    public function test_view_caseless_event_visible_to_owner_creator_or_direccion(): void
    {
        $owner = $this->userWithRole(UserRole::Abogado->value);
        $stranger = $this->userWithRole(UserRole::Abogado->value);
        $direccion = $this->userWithRole(UserRole::Direccion->value);

        $event = Event::factory()->create([
            'case_id' => null,
            'user_id' => $owner->id,
            'created_by' => $owner->id,
        ]);

        self::assertTrue($this->policy->view($owner, $event));
        self::assertTrue($this->policy->view($direccion, $event));
        self::assertFalse($this->policy->view($stranger, $event));

        $createdByStranger = Event::factory()->create([
            'case_id' => null,
            'user_id' => $owner->id,
            'created_by' => $stranger->id,
        ]);
        self::assertTrue($this->policy->view($stranger, $createdByStranger));
    }

    public function test_view_requires_events_view_permission(): void
    {
        $noPerm = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $event = Event::factory()->create(['case_id' => null, 'user_id' => $noPerm->id]);

        self::assertFalse($this->policy->view($noPerm, $event));
    }

    public function test_create_requires_events_create_and_case_access(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->policy->create($abogado));
        self::assertTrue($this->policy->create($abogado, $ownCase));
        self::assertFalse($this->policy->create($abogado, $foreignCase));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->create($soloLectura));
    }

    public function test_update_requires_events_update_and_view(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'case_id' => null,
            'user_id' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        self::assertTrue($this->policy->update($abogado, $event));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->update($soloLectura, $event));
    }

    public function test_delete_admin_direccion_or_creator_with_events_delete(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $event = Event::factory()->create(['case_id' => null]);
        self::assertTrue($this->policy->delete($direccion, $event));
    }

    public function test_delete_creator_without_events_delete_can_only_clean_own(): void
    {
        // abogado: tiene events.update pero NO events.delete.
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $otherUser = $this->userWithRole(UserRole::Abogado->value);
        $ownEvent = Event::factory()->create([
            'case_id' => null,
            'user_id' => $abogado->id,
            'created_by' => $abogado->id,
        ]);
        $otherEvent = Event::factory()->create([
            'case_id' => null,
            'user_id' => $abogado->id,
            'created_by' => $otherUser->id,
        ]);

        self::assertTrue($this->policy->delete($abogado, $ownEvent));
        self::assertFalse($this->policy->delete($abogado, $otherEvent));
    }

    public function test_delete_blocked_without_update_permission(): void
    {
        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        $event = Event::factory()->create([
            'case_id' => null,
            'created_by' => $soloLectura->id,
        ]);

        self::assertFalse($this->policy->delete($soloLectura, $event));
    }
}
