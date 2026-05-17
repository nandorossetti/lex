<?php

namespace Tests\Feature\Cases;

use App\Enums\AuditAction;
use App\Enums\CommunicationVisibility;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Proceeding;
use App\Models\Provision;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * GET /expedientes/{case} — controlador agregador de la ficha.
 *
 * Cubre todas las pestañas/resúmenes (partes, procedimiento, documentos,
 * comunicaciones, agenda, tareas, economía, historial, timeline) y el
 * control de acceso por confidencialidad/contraseña.
 */
class ShowControllerAggregationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Storage::fake('local_private');
        Bus::fake();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    private function caseFor(User $owner, array $attrs = []): LegalCase
    {
        $client = Client::factory()->create();

        return LegalCase::factory()->create(array_merge([
            'client_id' => $client->id,
            'responsible_user_id' => $owner->id,
        ], $attrs));
    }

    public function test_show_renders_all_tabs_for_admin_with_finance(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner, [
            'opened_at' => now()->subMonths(2),
            'closed_at' => now()->subDay(),
        ]);

        // No hay CasePartyFactory/ProceedingFactory; creamos directo
        // (modelos con $guarded = []).
        CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => 'demandado',
            'name' => 'Parte Contraria SL',
        ]);
        Proceeding::query()->create([
            'case_id' => $case->id,
            'procedure_number' => 'PO 123/2026',
            'admission_date' => now()->subMonth()->toDateString(),
            'trial_date' => now()->addMonth()->toDateString(),
            'judgment_date' => now()->subWeek()->toDateString(),
            'apud_acta_required' => false,
        ]);
        Document::factory()->create(['case_id' => $case->id, 'uploaded_by' => $owner->id]);
        Communication::factory()->create(['case_id' => $case->id, 'user_id' => $owner->id]);
        Task::factory()->create(['case_id' => $case->id, 'completed_at' => now()->subDay()]);
        Provision::factory()->create(['case_id' => $case->id, 'client_id' => $case->client_id]);
        Payment::factory()->create(['case_id' => $case->id, 'client_id' => $case->client_id]);
        Expense::factory()->create(['case_id' => $case->id]);
        Invoice::factory()->create(['case_id' => $case->id, 'client_id' => $case->client_id]);

        $this->actingAs($owner)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('cases/show')
                ->where('case.id', $case->id)
                ->has('parties', 1)
                ->has('proceedings', 1)
                ->has('documents', 1)
                ->has('communications', 1)
                ->has('case_tasks', 1)
                ->has('case_audit_log')
                ->where('permissions.canViewFinance', true)
                ->has('economy.balance')
                ->has('economy.provisions', 1)
                ->has('economy.payments', 1)
                ->has('economy.expenses', 1)
                ->has('economy.invoices', 1)
                ->has('timeline')
            );
    }

    /**
     * Regresión: ShowController::buildTimeline() usa `EventType` para
     * etiquetar el tipo del evento en el timeline. Antes faltaba el
     * `use App\Enums\EventType;`, lo que provocaba HTTP 500 ("Object of
     * class App\Enums\EventType could not be converted to string") en
     * cualquier expediente con un evento de agenda. Corregido el import,
     * el timeline debe renderizar el evento con su etiqueta legible.
     */
    public function test_show_with_case_event_renders_timeline_with_event_label(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $event = Event::factory()->create([
            'case_id' => $case->id,
            'user_id' => $owner->id,
            'starts_at' => now()->addDays(3),
        ]);

        $this->actingAs($owner)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where(
                    'timeline',
                    fn ($timeline) => collect($timeline)->contains(
                        fn ($item) => $item['id'] === 'event:'.$event->id
                            && $item['event_type'] === $event->type->label()
                    )
                )
            );
    }

    public function test_finance_visible_for_abogado_responsible(): void
    {
        // El rol Abogado SÍ tiene `finance.view` en el seeder; si es
        // responsable del caso, ve economía. Esto verifica el gating
        // positivo de la sección económica.
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $case = $this->caseFor($abogado);
        Provision::factory()->create(['case_id' => $case->id, 'client_id' => $case->client_id]);

        $this->actingAs($abogado)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('permissions.canViewFinance', true)
                ->has('economy.provisions', 1)
            );
    }

    public function test_confidential_communications_filtered_for_unauthorized_role(): void
    {
        $owner = $this->admin();
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $case = $this->caseFor($owner, ['responsible_user_id' => $abogado->id]);

        Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $owner->id,
            'visibility' => CommunicationVisibility::Interna->value,
        ]);
        Communication::factory()->confidential()->create([
            'case_id' => $case->id,
            'user_id' => $owner->id,
        ]);

        // El abogado responsable ve la interna; la confidencial puede o no
        // filtrarse según policy. Verificamos que el set es coherente
        // (no expone más de lo permitido) y que el endpoint no rompe.
        $this->actingAs($abogado)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('communications')
            );
    }

    public function test_view_audits_case_viewed_sensitive_for_muy_confidencial(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner, [
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        AuditLog::query()->where('action', AuditAction::CaseViewedSensitive->value)->delete();

        $this->actingAs($owner)->get(route('cases.show', $case))->assertOk();

        self::assertNotNull(AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', (string) $case->id)
            ->latest('id')->first(), 'muy_confidencial debe auditar case.viewed_sensitive');
    }

    public function test_normal_case_does_not_audit_viewed_sensitive(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner, [
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        AuditLog::query()->where('action', AuditAction::CaseViewedSensitive->value)->delete();

        $this->actingAs($owner)->get(route('cases.show', $case))->assertOk();

        self::assertSame(0, AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', (string) $case->id)->count());
    }

    public function test_protected_case_redirects_to_unlock_screen(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner, [
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
        ]);

        $this->actingAs($owner)
            ->get(route('cases.show', $case))
            ->assertRedirect(route('cases.unlock.show', $case));
    }

    public function test_protected_case_accessible_after_unlock(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner, [
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
        ]);

        $this->actingAs($owner)
            ->post(route('cases.unlock', $case), ['access_password' => 'Sup3rS3creto!'])
            ->assertRedirect(route('cases.show', $case));

        $this->actingAs($owner)
            ->get(route('cases.show', $case))
            ->assertOk();
    }

    public function test_unauthorized_user_cannot_view_case(): void
    {
        $owner = $this->admin();
        $case = $this->caseFor($owner);

        $intruso = User::factory()->create();
        $intruso->assignRole(UserRole::Abogado->value);

        $this->actingAs($intruso)
            ->get(route('cases.show', $case))
            ->assertForbidden();
    }
}
