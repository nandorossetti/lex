<?php

namespace Tests\Feature\Communications;

use App\Enums\AuditAction;
use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Creación de comunicaciones (Fase 5).
 *
 * Reglas:
 *  - admin/dirección/abogado/administrativo con `communications.create`
 *    pueden crear.
 *  - Required: case_id, type, direction, occurred_at.
 *  - Audit `communication.created` con whitelist (`type, direction,
 *    visibility`); `summary` redactado.
 *  - `occurred_at` no puede ser muy futuro (> now()+5min se rechaza).
 */
class CommunicationCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function caseFor(?User $responsible = null): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible?->id,
        ]);
    }

    public function test_admin_can_create_communication(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();
        $this->actingAs($admin);
        AuditLog::query()->delete();

        $response = $this->post(route('communications.store', $case), [
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            'occurred_at' => now()->subHour()->toIso8601String(),
            'subject' => 'Llamada de seguimiento',
            'summary' => 'Cliente confirma documentación pendiente.',
            'visibility' => CommunicationVisibility::Interna->value,
        ]);

        $response->assertRedirect();
        self::assertSame(1, Communication::query()->count());

        $com = Communication::query()->first();
        self::assertSame($case->id, $com->case_id);
        self::assertSame($admin->id, $com->user_id);
        self::assertSame(CommunicationType::Llamada, $com->type);
    }

    public function test_creation_records_audit_with_whitelist_and_redacts_summary(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();
        $this->actingAs($admin);
        AuditLog::query()->delete();

        $this->post(route('communications.store', $case), [
            'type' => CommunicationType::Email->value,
            'direction' => CommunicationDirection::Entrante->value,
            'occurred_at' => now()->subDay()->toIso8601String(),
            'subject' => 'Documentación adicional',
            'summary' => 'Cliente envía DNI escaneado y nóminas — PII.',
            'visibility' => CommunicationVisibility::Interna->value,
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CommunicationCreated->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'communication.created audit must exist');

        // Whitelist: type/direction/visibility presentes.
        self::assertSame(CommunicationType::Email->value, $log->new_values['type'] ?? null);
        self::assertSame(CommunicationDirection::Entrante->value, $log->new_values['direction'] ?? null);
        self::assertSame(CommunicationVisibility::Interna->value, $log->new_values['visibility'] ?? null);

        // Sensible: summary y subject NO deben aparecer en el log.
        self::assertArrayNotHasKey('summary', $log->new_values ?? []);
        self::assertArrayNotHasKey('next_action', $log->new_values ?? []);
    }

    public function test_requires_type_direction_occurred_at(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();
        $this->actingAs($admin);

        $response = $this->post(route('communications.store', $case), [
            // sin type/direction/occurred_at
            'subject' => 'foo',
        ]);

        $response->assertSessionHasErrors(['type', 'direction', 'occurred_at']);
        self::assertSame(0, Communication::query()->count());
    }

    public function test_rejects_future_occurred_at(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();
        $this->actingAs($admin);

        $response = $this->post(route('communications.store', $case), [
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            'occurred_at' => now()->addHours(2)->toIso8601String(),
        ]);

        $response->assertSessionHasErrors('occurred_at');
        self::assertSame(0, Communication::query()->count());
    }

    public function test_accepts_occurred_at_within_5min_clock_skew(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $case = $this->caseFor();
        $this->actingAs($admin);

        $this->post(route('communications.store', $case), [
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            // 2 min en el futuro debería estar dentro del margen aceptado.
            'occurred_at' => now()->addMinutes(2)->toIso8601String(),
        ])->assertRedirect();

        self::assertSame(1, Communication::query()->count());
    }
}
