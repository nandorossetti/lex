<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\ChangeCaseStatus;
use App\Enums\AuditAction;
use App\Enums\CaseStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Máquina de estados del expediente.
 *
 * Regla rígida del MVP (CLAUDE.md sec. 1 — Fase 3 + ADR-0014):
 *   - Salir de `archivado` está prohibido (revertir desde archivado no se permite).
 *   - El resto de transiciones es permisivo (cualquier estado → cualquier otro).
 */
class CaseStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_can_transition_to_returns_false_when_origin_is_archivado(): void
    {
        // Cualquier transición desde archivado debe estar prohibida.
        foreach (CaseStatus::cases() as $target) {
            if ($target === CaseStatus::Archivado) {
                continue; // archivado → archivado es no-op, no aplica.
            }
            self::assertFalse(
                CaseStatus::Archivado->canTransitionTo($target),
                "archivado → {$target->value} no debe estar permitido"
            );
        }
    }

    public function test_can_transition_to_is_permissive_for_non_archivado_origins(): void
    {
        // De cualquier estado distinto de archivado a cualquier otro estado
        // distinto del mismo origen, la transición está permitida en MVP.
        $sample = [CaseStatus::Abierto, CaseStatus::EnTramite, CaseStatus::PendienteJuzgado];

        foreach ($sample as $origin) {
            foreach (CaseStatus::cases() as $target) {
                if ($origin === $target) {
                    continue;
                }
                self::assertTrue(
                    $origin->canTransitionTo($target),
                    "{$origin->value} → {$target->value} debería estar permitido"
                );
            }
        }
    }

    public function test_change_case_status_action_persists_status_and_records_audit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Abierto->value,
        ]);

        AuditLog::query()->delete();

        /** @var ChangeCaseStatus $action */
        $action = app(ChangeCaseStatus::class);
        $action($case, CaseStatus::EnTramite, $admin);

        $case->refresh();
        $current = $case->status instanceof \BackedEnum
            ? $case->status->value
            : (string) $case->status;
        self::assertSame(CaseStatus::EnTramite->value, $current);

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseStatusChanged->value)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'Debe existir audit log case.status_changed');
        self::assertSame(CaseStatus::Abierto->value, $log->old_values['status'] ?? null);
        self::assertSame(CaseStatus::EnTramite->value, $log->new_values['status'] ?? null);
    }

    public function test_change_case_status_from_archivado_throws_invalid_transition(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => CaseStatus::Archivado->value,
        ]);

        /** @var ChangeCaseStatus $action */
        $action = app(ChangeCaseStatus::class);

        $this->expectException(\Throwable::class); // InvalidStatusTransition o similar
        $action($case, CaseStatus::Abierto, $admin);
    }
}
