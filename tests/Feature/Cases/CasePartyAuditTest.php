<?php

namespace Tests\Feature\Cases;

use App\Enums\AuditAction;
use App\Enums\PartyRole;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * B-1, B-2 del audit de seguridad Fase 3: las mutaciones de partes deben dejar
 * trazabilidad. Sin esto un cambio de procurador/letrado/cliente queda invisible.
 */
class CasePartyAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function setupAdminCase(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        return [$admin, $case, $client];
    }

    public function test_adding_party_records_case_party_created_audit(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);
        AuditLog::query()->delete();

        $this->post(route('case-parties.store', $case), [
            'party_type' => PartyRole::ProcuradorContrario->value,
            'name' => 'Procurador Contrario SLP',
            'email' => 'procuradorcontrario@example.com',
            'phone' => '+34 600 000 100',
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CasePartyCreated->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'case_party.created audit must be recorded');
        // PII de terceros (email/phone) NO debe persistir en el log.
        self::assertArrayNotHasKey('email', $log->new_values ?? []);
        self::assertArrayNotHasKey('phone', $log->new_values ?? []);
        // Whitelist operativa sí: party_type identifica la naturaleza del cambio.
        self::assertSame(PartyRole::ProcuradorContrario->value, $log->new_values['party_type'] ?? null);
    }

    public function test_updating_party_records_case_party_updated_audit_with_redacted_pii(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);

        $party = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Demandado->value,
            'name' => 'Original',
            'phone' => '+34 600 000 200',
        ]);

        AuditLog::query()->delete();

        $this->put(route('case-parties.update', [$case, $party]), [
            'party_type' => PartyRole::Demandado->value,
            'name' => 'Renombrado',
            'phone' => '+34 600 000 999',
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CasePartyUpdated->value)
            ->where('entity_id', $party->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case_party.updated audit must be recorded');
        // Diff de campos NO sensibles (name) sí aparece.
        self::assertSame('Original', $log->old_values['name'] ?? null);
        self::assertSame('Renombrado', $log->new_values['name'] ?? null);
        // PII (phone) redactada del diff.
        self::assertArrayNotHasKey('phone', $log->old_values ?? []);
        self::assertArrayNotHasKey('phone', $log->new_values ?? []);
    }

    public function test_deleting_party_records_case_party_deleted_audit(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);

        $party = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Demandante->value,
            'name' => 'Para borrar',
        ]);

        AuditLog::query()->delete();

        $this->delete(route('case-parties.destroy', [$case, $party]))
            ->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CasePartyDeleted->value)
            ->where('entity_id', $party->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case_party.deleted audit must be recorded by HTTP DELETE');
        // En deleted se conserva snapshot de campos no sensibles (party_type, name) para forensics.
        self::assertSame(PartyRole::Demandante->value, $log->old_values['party_type'] ?? null);
    }
}
