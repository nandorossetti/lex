<?php

namespace Tests\Feature\Calendar;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Agenda (Fase 6) — rango temporal, scoping contextual y filtros.
 *
 * Reglas cubiertas:
 *  - Solo eventos con starts_at >= now()-7d.
 *  - admin/dirección ven todos; abogado solo propios/creados/casos a su cargo.
 *  - Filtros type/status en servidor.
 *  - Sin permiso events.view → 403.
 */
class CalendarIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function caseFor(?User $responsible = null): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible?->id,
        ]);
    }

    public function test_index_requires_events_view_permission(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $this->actingAs($u)
            ->get(route('calendar.index'))
            ->assertForbidden();
    }

    public function test_old_events_outside_window_are_excluded(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);

        Event::factory()->create(['starts_at' => now()->addDays(3), 'title' => 'Futuro']);
        Event::factory()->create(['starts_at' => now()->subDays(30), 'title' => 'Muy viejo']);

        $this->actingAs($admin)
            ->get(route('calendar.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('calendar/index')
                ->has('events', 1)
                ->where('events.0.title', 'Futuro'));
    }

    public function test_abogado_only_sees_scoped_events(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $stranger = $this->userWithRole(UserRole::Abogado->value);

        Event::factory()->create(['user_id' => $abogado->id, 'created_by' => $abogado->id, 'starts_at' => now()->addDay()]);
        $myCase = $this->caseFor($abogado);
        Event::factory()->create(['case_id' => $myCase->id, 'user_id' => $stranger->id, 'created_by' => $stranger->id, 'starts_at' => now()->addDay()]);
        Event::factory()->create(['user_id' => $stranger->id, 'created_by' => $stranger->id, 'starts_at' => now()->addDay()]);

        $this->actingAs($abogado)
            ->get(route('calendar.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('events', 2));
    }

    public function test_filter_by_type_and_status(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);

        Event::factory()->trial()->create(['status' => EventStatus::Programado->value, 'starts_at' => now()->addDay()]);
        Event::factory()->create(['type' => EventType::Reunion->value, 'status' => EventStatus::Cancelado->value, 'starts_at' => now()->addDay()]);

        $this->actingAs($admin)
            ->get(route('calendar.index', [
                'type' => EventType::Juicio->value,
                'status' => EventStatus::Programado->value,
            ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->has('events', 1)
                ->where('events.0.type', EventType::Juicio->value)
                ->where('filters.type', EventType::Juicio->value)
                ->where('filters.status', EventStatus::Programado->value));
    }
}
