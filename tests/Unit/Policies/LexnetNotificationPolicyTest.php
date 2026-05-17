<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\LexnetNotification;
use App\Policies\LexnetNotificationPolicy;

class LexnetNotificationPolicyTest extends PolicyTestCase
{
    private LexnetNotificationPolicy $policy;

    private LexnetNotification $notification;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new LexnetNotificationPolicy;
        $this->notification = LexnetNotification::factory()->create();
    }

    public function test_view_and_viewany_require_lexnet_view(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        self::assertTrue($this->policy->viewAny($abogado));
        self::assertTrue($this->policy->view($abogado, $this->notification));
        self::assertTrue($this->policy->downloadFile($abogado, $this->notification));

        self::assertFalse($this->policy->viewAny($contabilidad));
        self::assertFalse($this->policy->view($contabilidad, $this->notification));
        self::assertFalse($this->policy->downloadFile($contabilidad, $this->notification));
    }

    public function test_create_requires_lexnet_upload(): void
    {
        self::assertTrue($this->policy->create($this->userWithRole(UserRole::Abogado->value)));
        self::assertFalse($this->policy->create($this->userWithRole(UserRole::SoloLectura->value)));
    }

    public function test_acknowledge_and_archive_require_lexnet_acknowledge(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);

        self::assertTrue($this->policy->acknowledge($abogado, $this->notification));
        self::assertTrue($this->policy->archive($abogado, $this->notification));
        self::assertFalse($this->policy->acknowledge($soloLectura, $this->notification));
        self::assertFalse($this->policy->archive($soloLectura, $this->notification));
    }

    public function test_link_requires_lexnet_link(): void
    {
        self::assertTrue($this->policy->link($this->userWithRole(UserRole::Administrativo->value), $this->notification));
        self::assertFalse($this->policy->link($this->userWithRole(UserRole::SoloLectura->value), $this->notification));
    }

    public function test_delete_requires_permission_and_admin_or_direccion_role(): void
    {
        // Dirección tiene lexnet.delete y rol direccion → permitido.
        self::assertTrue($this->policy->delete($this->userWithRole(UserRole::Direccion->value), $this->notification));

        // Abogado no tiene lexnet.delete.
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Abogado->value), $this->notification));

        // Solo lectura tampoco.
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::SoloLectura->value), $this->notification));
    }
}
