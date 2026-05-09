<?php

namespace Tests\Feature\Cases;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Integridad referencial `cases.client_id` con restrictOnDelete (Migración).
 *
 *  - `delete()` (soft) en Client NO viola la FK (la fila persiste).
 *  - `forceDelete()` en Client con expedientes vivos lanza QueryException
 *    por restrict en BD.
 *  - El soft delete del cliente permite restaurarlo y la relación con el caso
 *    sigue intacta.
 */
class CaseClientFkTest extends TestCase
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

    public function test_soft_deleting_client_does_not_break_case_relation(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        $client->delete();

        // La fila clients sigue existiendo.
        self::assertSoftDeleted('clients', ['id' => $client->id]);

        // El caso sigue apuntando al mismo client_id.
        $case->refresh();
        self::assertSame($client->id, $case->client_id);

        // La relación devuelve el cliente con `withTrashed`.
        $loaded = LegalCase::query()->find($case->id);
        self::assertNotNull(
            $loaded?->client()->withTrashed()->first(),
            'Debe poder cargarse el cliente soft-deleted vía withTrashed'
        );
    }

    public function test_force_deleting_client_with_live_cases_throws_query_exception(): void
    {
        $client = Client::factory()->create();
        LegalCase::factory()->create(['client_id' => $client->id]);

        $this->expectException(QueryException::class);

        // PostgreSQL restrict_on_delete debe lanzar SQLSTATE 23503.
        $client->forceDelete();
    }

    public function test_restoring_soft_deleted_client_keeps_relation_intact(): void
    {
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create(['client_id' => $client->id]);

        $client->delete();
        $client->restore();

        $case->refresh();
        self::assertSame(
            $client->id,
            $case->client_id,
            'Tras restaurar el cliente, la relación con el caso debe persistir'
        );

        // El cliente vuelve a estar visible sin withTrashed.
        $reloaded = Client::query()->find($client->id);
        self::assertNotNull($reloaded);
        self::assertNull($reloaded->deleted_at);
    }
}
