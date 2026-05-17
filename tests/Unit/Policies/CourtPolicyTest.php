<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\Court;
use App\Policies\CourtPolicy;

class CourtPolicyTest extends PolicyTestCase
{
    private CourtPolicy $policy;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new CourtPolicy;
        $this->court = Court::factory()->create();
    }

    public function test_any_role_can_view_courts(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->userWithRole($role->value);
            self::assertTrue($this->policy->viewAny($user), "viewAny for {$role->value}");
            self::assertTrue($this->policy->view($user, $this->court), "view for {$role->value}");
        }
    }

    public function test_only_direccion_and_administrativo_can_create_and_update(): void
    {
        $allowed = [UserRole::Direccion->value, UserRole::Administrativo->value];

        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Admin) {
                continue; // admin pasa por Gate::before, no por la policy.
            }
            $user = $this->userWithRole($role->value);
            $expected = in_array($role->value, $allowed, true);

            self::assertSame($expected, $this->policy->create($user), "create for {$role->value}");
            self::assertSame($expected, $this->policy->update($user, $this->court), "update for {$role->value}");
        }
    }

    public function test_only_direccion_can_delete(): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Admin) {
                continue;
            }
            $user = $this->userWithRole($role->value);
            $expected = $role === UserRole::Direccion;

            self::assertSame($expected, $this->policy->delete($user, $this->court), "delete for {$role->value}");
        }
    }
}
