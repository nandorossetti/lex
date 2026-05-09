<?php

namespace Tests\Feature\Cases;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Court;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Validación de fechas en `proceedings`:
 *  - admission_date <= trial_date <= judgment_date
 *
 * El FormRequest StoreProceedingRequest debe rechazar incoherencias.
 */
class ProceedingDateValidationTest extends TestCase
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

    private function makeCase(): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
        ]);
    }

    private function makeCourt(): Court
    {
        return Court::factory()->create();
    }

    public function test_trial_date_before_admission_date_returns_validation_error(): void
    {
        $case = $this->makeCase();
        $court = $this->makeCourt();

        $url = route('proceedings.store', ['case' => $case->id]);

        $response = $this->from(route('cases.show', $case))->post($url, [
            'court_id' => $court->id,
            'jurisdiction' => 'civil',
            'procedure_type' => 'Procedimiento ordinario',
            'admission_date' => '2026-03-01',
            'trial_date' => '2026-02-01', // anterior a admission_date
        ]);

        $response->assertSessionHasErrors('trial_date');
    }

    public function test_judgment_date_before_trial_date_returns_validation_error(): void
    {
        $case = $this->makeCase();
        $court = $this->makeCourt();

        $url = route('proceedings.store', ['case' => $case->id]);

        $response = $this->from(route('cases.show', $case))->post($url, [
            'court_id' => $court->id,
            'jurisdiction' => 'civil',
            'procedure_type' => 'Juicio verbal',
            'admission_date' => '2026-01-01',
            'trial_date' => '2026-03-01',
            'judgment_date' => '2026-02-15', // anterior a trial_date
        ]);

        $response->assertSessionHasErrors('judgment_date');
    }

    public function test_coherent_dates_pass_validation(): void
    {
        $case = $this->makeCase();
        $court = $this->makeCourt();

        $url = route('proceedings.store', ['case' => $case->id]);

        $response = $this->post($url, [
            'court_id' => $court->id,
            'jurisdiction' => 'civil',
            'procedure_type' => 'Procedimiento ordinario',
            'admission_date' => '2026-01-15',
            'trial_date' => '2026-03-10',
            'judgment_date' => '2026-04-20',
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();

        $this->assertDatabaseHas('proceedings', [
            'case_id' => $case->id,
            'court_id' => $court->id,
            'admission_date' => '2026-01-15',
            'trial_date' => '2026-03-10',
            'judgment_date' => '2026-04-20',
        ]);
    }
}
