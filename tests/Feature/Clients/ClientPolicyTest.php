<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de App\Policies\ClientPolicy.
 *
 * Matriz operativa (CLAUDE.md sec. 10 + RolesAndPermissionsSeeder):
 *
 *   role               | viewAny | view | create | update | delete
 *   admin              | sí      | sí   | sí     | sí     | sí
 *   direccion          | sí      | sí   | sí     | sí     | sí
 *   abogado            | sí      | sí   | sí     | sí     | no
 *   administrativo     | sí      | sí   | sí     | sí     | no
 *   contabilidad       | sí      | sí   | no     | no     | no
 *   colaborador_externo| no      | no   | no     | no     | no
 *   solo_lectura       | sí      | sí   | no     | no     | no
 */
class ClientPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, array{0: string, 1: array{viewAny:bool,view:bool,create:bool,update:bool,delete:bool}}> */
    public static function rolesProvider(): array
    {
        return [
            [UserRole::Admin->value,
                ['viewAny' => true, 'view' => true, 'create' => true, 'update' => true, 'delete' => true]],
            [UserRole::Direccion->value,
                ['viewAny' => true, 'view' => true, 'create' => true, 'update' => true, 'delete' => true]],
            [UserRole::Abogado->value,
                ['viewAny' => true, 'view' => true, 'create' => true, 'update' => true, 'delete' => false]],
            [UserRole::Administrativo->value,
                ['viewAny' => true, 'view' => true, 'create' => true, 'update' => true, 'delete' => false]],
            [UserRole::Contabilidad->value,
                ['viewAny' => true, 'view' => true, 'create' => false, 'update' => false, 'delete' => false]],
            [UserRole::ColaboradorExterno->value,
                ['viewAny' => false, 'view' => false, 'create' => false, 'update' => false, 'delete' => false]],
            [UserRole::SoloLectura->value,
                ['viewAny' => true, 'view' => true, 'create' => false, 'update' => false, 'delete' => false]],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array{viewAny:bool,view:bool,create:bool,update:bool,delete:bool}  $expected
     */
    #[DataProvider('rolesProvider')]
    public function test_role_authorization_matrix_for_clients(string $role, array $expected): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        $client = Client::factory()->create();

        self::assertSame(
            $expected['viewAny'],
            Gate::forUser($user)->allows('viewAny', Client::class),
            "[$role] viewAny mismatch"
        );
        self::assertSame(
            $expected['view'],
            Gate::forUser($user)->allows('view', $client),
            "[$role] view mismatch"
        );
        self::assertSame(
            $expected['create'],
            Gate::forUser($user)->allows('create', Client::class),
            "[$role] create mismatch"
        );
        self::assertSame(
            $expected['update'],
            Gate::forUser($user)->allows('update', $client),
            "[$role] update mismatch"
        );
        self::assertSame(
            $expected['delete'],
            Gate::forUser($user)->allows('delete', $client),
            "[$role] delete mismatch"
        );
    }

    public function test_user_with_no_role_cannot_perform_any_client_action(): void
    {
        $user = User::factory()->create(); // sin rol
        $client = Client::factory()->create();

        self::assertFalse(Gate::forUser($user)->allows('viewAny', Client::class));
        self::assertFalse(Gate::forUser($user)->allows('view', $client));
        self::assertFalse(Gate::forUser($user)->allows('create', Client::class));
        self::assertFalse(Gate::forUser($user)->allows('update', $client));
        self::assertFalse(Gate::forUser($user)->allows('delete', $client));
    }
}
