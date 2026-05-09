<?php

namespace Tests\Feature\Finance;

use App\Enums\PaymentMethod;
use App\Enums\ProvisionStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\Provision;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Flujo de estados de provisión (Fase 7).
 *
 * solicitada → recibe < requested → parcialmente_recibida
 * solicitada → recibe == requested → recibida
 * recibida puede luego marcarse cancelada/devuelta/aplicada manualmente.
 */
class ProvisionStatusFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LegalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(UserRole::Admin->value);
        $this->actingAs($this->admin);

        $client = Client::factory()->create();
        $this->case = LegalCase::factory()->create(['client_id' => $client->id]);
    }

    public function test_provision_solicitada_when_no_amount_received(): void
    {
        $response = $this->post(route('provisions.store', $this->case), [
            'requested_amount' => '100.00',
            'concept' => 'Provisión inicial',
            'requested_at' => '2026-05-09',
        ]);

        $response->assertRedirect();

        $provision = Provision::query()->where('case_id', $this->case->id)->firstOrFail();
        self::assertSame(ProvisionStatus::Solicitada, $provision->status);
        self::assertSame('0.00', (string) $provision->received_amount);
    }

    public function test_provision_partially_received(): void
    {
        $response = $this->post(route('provisions.store', $this->case), [
            'requested_amount' => '100.00',
            'received_amount' => '50.00',
            'concept' => 'Provisión inicial',
            'requested_at' => '2026-05-09',
            'received_at' => '2026-05-10',
            'payment_method' => PaymentMethod::Transferencia->value,
        ]);

        $response->assertRedirect();

        $provision = Provision::query()->where('case_id', $this->case->id)->firstOrFail();
        self::assertSame(ProvisionStatus::ParcialmenteRecibida, $provision->status);
    }

    public function test_provision_fully_received_when_received_equals_requested(): void
    {
        $response = $this->post(route('provisions.store', $this->case), [
            'requested_amount' => '100.00',
            'received_amount' => '100.00',
            'concept' => 'Provisión inicial',
            'requested_at' => '2026-05-09',
            'received_at' => '2026-05-09',
            'payment_method' => PaymentMethod::Transferencia->value,
        ]);

        $response->assertRedirect();

        $provision = Provision::query()->where('case_id', $this->case->id)->firstOrFail();
        self::assertSame(ProvisionStatus::Recibida, $provision->status);
    }

    public function test_received_amount_exceeding_requested_is_rejected(): void
    {
        $response = $this->post(route('provisions.store', $this->case), [
            'requested_amount' => '100.00',
            'received_amount' => '150.00',
            'concept' => 'X',
            'requested_at' => '2026-05-09',
        ]);

        $response->assertSessionHasErrors('received_amount');
    }

    public function test_update_recalculates_status_when_received_grows(): void
    {
        $provision = Provision::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'requested_amount' => '100.00',
            'received_amount' => '0.00',
            'status' => ProvisionStatus::Solicitada->value,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->put(route('provisions.update', $provision), [
            'received_amount' => '50.00',
            'received_at' => '2026-05-10',
        ]);

        $response->assertRedirect();
        $provision->refresh();
        self::assertSame(ProvisionStatus::ParcialmenteRecibida, $provision->status);

        $response = $this->put(route('provisions.update', $provision), [
            'received_amount' => '100.00',
        ]);

        $response->assertRedirect();
        $provision->refresh();
        self::assertSame(ProvisionStatus::Recibida, $provision->status);
    }

    public function test_explicit_terminal_status_overrides_heuristic(): void
    {
        $provision = Provision::factory()->create([
            'case_id' => $this->case->id,
            'client_id' => $this->case->client_id,
            'requested_amount' => '100.00',
            'received_amount' => '100.00',
            'status' => ProvisionStatus::Recibida->value,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->put(route('provisions.update', $provision), [
            'status' => ProvisionStatus::Devuelta->value,
        ]);

        $response->assertRedirect();
        $provision->refresh();
        self::assertSame(ProvisionStatus::Devuelta, $provision->status);
    }
}
