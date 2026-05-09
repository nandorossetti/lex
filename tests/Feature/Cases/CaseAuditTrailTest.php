<?php

namespace Tests\Feature\Cases;

use App\Enums\AuditAction;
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
 * Trail de auditoría de expedientes (Fase 3).
 *
 *  - case.created: solo claves operativas (whitelist), nunca title/notes/description.
 *  - case.status_changed: old.status + new.status.
 *  - case.archived: registra reason y archived_at.
 *  - case.viewed_sensitive: solo cuando confidentiality_level >= muy_confidencial.
 */
class CaseAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);
    }

    public function test_post_cases_creates_audit_with_operational_whitelist_only(): void
    {
        $client = Client::factory()->create();

        AuditLog::query()->where('action', AuditAction::CaseCreated->value)->delete();

        $response = $this->post(route('cases.store'), [
            'client_id' => $client->id,
            'title' => 'Asunto que NO debe acabar en audit',
            'subject' => 'Materia de prueba',
            'description' => 'Descripción de prueba',
            'legal_area' => 'civil',
            'status' => 'abierto',
            'priority' => 'normal',
            'opened_at' => '2026-05-09',
            'notes' => 'Notas internas confidenciales',
        ]);
        $response->assertRedirect();

        $case = LegalCase::query()->where('client_id', $client->id)->latest('id')->firstOrFail();

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseCreated->value)
            ->where('entity_type', LegalCase::class)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case.created audit no registrado');
        self::assertNull($log->old_values);

        $new = $log->new_values ?? [];

        // PII / texto libre NO debe duplicarse en audit_logs.
        self::assertArrayNotHasKey('title', $new, 'title NO debe estar en new_values');
        self::assertArrayNotHasKey('description', $new, 'description NO debe estar en new_values');
        self::assertArrayNotHasKey('notes', $new, 'notes NO debe estar en new_values');
        self::assertArrayNotHasKey('subject', $new, 'subject NO debe estar en new_values');

        // Whitelist operativa: legal_area, status, confidentiality_level.
        self::assertSame('civil', $new['legal_area'] ?? null);
        self::assertSame('abierto', $new['status'] ?? null);
    }

    public function test_changing_status_records_status_changed_audit_with_old_and_new(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => 'abierto',
        ]);

        AuditLog::query()->delete();

        // Forzar el flujo HTTP de update (PUT /expedientes/{case}).
        $response = $this->put(route('cases.update', $case), [
            'client_id' => $client->id,
            'title' => $case->title,
            'legal_area' => $case->legal_area instanceof \BackedEnum
                ? $case->legal_area->value : (string) $case->legal_area,
            'status' => 'en_tramite',
            'opened_at' => optional($case->opened_at)->toDateString() ?? '2026-05-09',
        ]);
        $response->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseStatusChanged->value)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case.status_changed audit no registrado');
        self::assertSame('abierto', $log->old_values['status'] ?? null);
        self::assertSame('en_tramite', $log->new_values['status'] ?? null);
    }

    public function test_archiving_case_records_case_archived_audit(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'status' => 'cerrado',
        ]);

        AuditLog::query()->delete();

        $response = $this->post(route('cases.archive', $case), [
            'reason' => 'Asunto resuelto, archivado tras sentencia firme.',
        ]);
        $response->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseArchived->value)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case.archived audit no registrado');
    }

    public function test_viewing_sensitive_case_records_viewed_sensitive_audit(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => 'muy_confidencial',
        ]);

        AuditLog::query()->delete();

        $this->get(route('cases.show', $case))->assertOk();

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'case.viewed_sensitive audit no registrado');
        self::assertSame(
            'muy_confidencial',
            $log->metadata['confidentiality_level'] ?? null,
            'metadata.confidentiality_level debe estar registrado'
        );
    }

    public function test_viewing_normal_case_does_not_record_viewed_sensitive_audit(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => 'normal',
        ]);

        AuditLog::query()->delete();

        $this->get(route('cases.show', $case))->assertOk();

        $count = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', $case->id)
            ->count();

        self::assertSame(
            0,
            $count,
            'Acceso a caso confidencialidad=normal no debe disparar viewed_sensitive'
        );
    }
}
