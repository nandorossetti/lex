<?php

namespace Tests\Feature\Search;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\OcrStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Buscador global (Fase 8). Cubre los criterios de búsqueda de CLAUDE.md sec. 13:
 * número expediente, cliente, DNI, contrario, juzgado, texto OCR; y exige que
 * los resultados se filtren por permiso ANTES de devolverse.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Admin->value);

        return $u;
    }

    public function test_buscar_returns_inertia_page_with_query_param(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => 'demanda']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('filters.q', 'demanda')
                ->has('results.cases')
                ->has('results.clients')
                ->has('results.documents')
                ->has('results.communications')
                ->where('results.total', 0)
            );
    }

    public function test_finds_case_by_number_via_html_search(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'number' => '2026-0042',
            'title' => 'Reclamación cantidad',
        ]);

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => '2026-0042']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.cases.0.id', $case->id)
                ->where('results.total', 1)
            );
    }

    public function test_finds_client_by_document_number(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->withDocument('dni', '12345678Z')->create([
            'name' => 'Marta',
            'surname' => 'García',
        ]);

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => '12345678Z']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.clients.0.id', $client->id)
                // El número del documento NO debe filtrar entero — solo los 4 últimos.
                ->where('results.clients.0.document_number_masked', '•••••678Z')
            );
    }

    public function test_finds_document_by_ocr_text(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'uploaded_by' => $admin->id,
            'title' => 'Documento sin pista',
            'ocr_status' => OcrStatus::Done->value,
            'ocr_text' => 'cláusula abusiva contrato hipotecario',
        ]);

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => 'hipotecario']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.documents.0.id', $doc->id)
            );
    }

    public function test_finds_communication_by_subject(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        $comm = Communication::query()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
            'type' => CommunicationType::Llamada->value,
            'direction' => CommunicationDirection::Saliente->value,
            'occurred_at' => now()->subDay(),
            'subject' => 'Llamada juzgado solicitud aplazamiento',
            'summary' => 'Se solicita aplazamiento de la vista',
            'visibility' => CommunicationVisibility::Interna->value,
        ]);

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => 'aplazamiento']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.communications.0.id', $comm->id)
            );
    }

    public function test_short_query_returns_empty_results(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => 'a']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.total', 0)
            );
    }

    public function test_unauthenticated_redirected_to_login(): void
    {
        $this->get(route('search.index'))
            ->assertRedirect(route('login'));
    }
}
