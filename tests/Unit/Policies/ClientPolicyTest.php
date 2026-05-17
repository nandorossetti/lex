<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\Client;
use App\Policies\ClientPolicy;

class ClientPolicyTest extends PolicyTestCase
{
    private ClientPolicy $policy;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ClientPolicy;
        $this->client = Client::factory()->create();
    }

    public function test_viewany_requires_clients_viewany(): void
    {
        self::assertTrue($this->policy->viewAny($this->userWithRole(UserRole::Abogado->value)));
        self::assertFalse($this->policy->viewAny($this->userWithRole(UserRole::ColaboradorExterno->value)));
    }

    public function test_view_requires_clients_view(): void
    {
        self::assertTrue($this->policy->view($this->userWithRole(UserRole::SoloLectura->value), $this->client));
        self::assertFalse($this->policy->view($this->userWithRole(UserRole::ColaboradorExterno->value), $this->client));
    }

    public function test_create_requires_clients_create(): void
    {
        self::assertTrue($this->policy->create($this->userWithRole(UserRole::Administrativo->value)));
        self::assertFalse($this->policy->create($this->userWithRole(UserRole::Contabilidad->value)));
        self::assertFalse($this->policy->create($this->userWithRole(UserRole::SoloLectura->value)));
    }

    public function test_update_requires_clients_update(): void
    {
        self::assertTrue($this->policy->update($this->userWithRole(UserRole::Abogado->value), $this->client));
        self::assertFalse($this->policy->update($this->userWithRole(UserRole::SoloLectura->value), $this->client));
    }

    public function test_delete_requires_clients_delete(): void
    {
        self::assertTrue($this->policy->delete($this->userWithRole(UserRole::Direccion->value), $this->client));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Abogado->value), $this->client));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Administrativo->value), $this->client));
    }
}
