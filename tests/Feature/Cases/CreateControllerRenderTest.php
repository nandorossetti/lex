<?php

namespace Tests\Feature\Cases;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de App\Http\Controllers\Cases\CreateController: render del
 * formulario de alta con opciones (áreas, estados, prioridades, niveles de
 * confidencialidad) y autorización por permiso `cases.create`.
 */
class CreateControllerRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_renders_create_form_with_options_for_abogado(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);

        $this->actingAs($user)
            ->get(route('cases.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('cases/create')
                ->has('options.legal_areas')
                ->has('options.statuses')
                ->has('options.priorities')
                ->has('options.confidentiality_levels')
                ->where('options.legal_areas.0', fn ($a) => isset($a['value'], $a['label']))
            );
    }

    public function test_forbidden_for_role_without_cases_create_permission(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::SoloLectura->value);

        $this->actingAs($user)
            ->get(route('cases.create'))
            ->assertForbidden();
    }
}
