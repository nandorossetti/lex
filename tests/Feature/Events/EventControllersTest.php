<?php

namespace Tests\Feature\Events;

use App\Enums\EventType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\Reminder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Controladores de eventos (Fase 6): Store / Update / Destroy.
 *
 * Cubre: autorización por rol/contexto, validación de FormRequest,
 * sincronización de recordatorios, redirección a caso vs agenda y
 * borrado autorizado/denegado.
 */
class EventControllersTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => EventType::Reunion->value,
            'title' => 'Reunión con cliente',
            'starts_at' => now()->addDays(5)->toIso8601String(),
        ], $overrides);
    }

    public function test_abogado_can_create_event_without_case(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $this->actingAs($abogado)
            ->post(route('events.store'), $this->payload())
            ->assertRedirect(route('calendar.index'));

        self::assertDatabaseHas('events', ['title' => 'Reunión con cliente']);
    }

    public function test_event_with_case_redirects_to_case_and_syncs_reminders(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $this->actingAs($abogado)
            ->post(route('events.store'), $this->payload([
                'case_id' => $case->id,
                'reminder_policy' => ['days_before' => [7, 1]],
            ]))
            ->assertRedirect(route('cases.show', $case->id));

        $event = Event::query()->where('case_id', $case->id)->firstOrFail();
        self::assertSame(2, Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->count());
    }

    public function test_contabilidad_cannot_create_event(): void
    {
        $u = $this->userWithRole(UserRole::Contabilidad->value);

        $this->actingAs($u)
            ->post(route('events.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_validation_rejects_missing_title_and_bad_dates(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $this->actingAs($abogado)
            ->from(route('calendar.index'))
            ->post(route('events.store'), [
                'type' => EventType::Reunion->value,
                'starts_at' => now()->addDay()->toIso8601String(),
                'ends_at' => now()->toIso8601String(),
            ])
            ->assertSessionHasErrors(['title', 'ends_at']);
    }

    public function test_validation_rejects_invalid_meeting_url(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $this->actingAs($abogado)
            ->from(route('calendar.index'))
            ->post(route('events.store'), $this->payload([
                'meeting_url' => 'not-a-url',
            ]))
            ->assertSessionHasErrors(['meeting_url']);
    }

    public function test_abogado_can_update_own_event(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'user_id' => $abogado->id,
            'created_by' => $abogado->id,
            'starts_at' => now()->addDays(10),
        ]);

        $this->actingAs($abogado)
            ->put(route('events.update', $event), [
                'title' => 'Título actualizado',
            ])
            ->assertRedirect(route('calendar.index'));

        self::assertSame('Título actualizado', $event->fresh()->title);
    }

    public function test_non_owner_abogado_cannot_update_foreign_event(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'user_id' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->put(route('events.update', $event), ['title' => 'Hack'])
            ->assertForbidden();
    }

    public function test_creator_can_delete_own_event(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'user_id' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->delete(route('events.destroy', $event))
            ->assertRedirect(route('calendar.index'));

        // Event usa SoftDeletes: la fila persiste con deleted_at para auditoría.
        self::assertSoftDeleted('events', ['id' => $event->id]);
    }

    public function test_non_creator_abogado_cannot_delete_foreign_event(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $other = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'user_id' => $other->id,
            'created_by' => $other->id,
        ]);

        $this->actingAs($abogado)
            ->delete(route('events.destroy', $event))
            ->assertForbidden();

        self::assertDatabaseHas('events', ['id' => $event->id]);
    }

    public function test_direccion_can_delete_any_event(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $event = Event::factory()->create([
            'user_id' => $abogado->id,
            'created_by' => $abogado->id,
        ]);

        $this->actingAs($direccion)
            ->delete(route('events.destroy', $event))
            ->assertRedirect();

        self::assertSoftDeleted('events', ['id' => $event->id]);
    }

    public function test_destroy_event_with_case_redirects_to_case(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $case = $this->caseFor($direccion);
        $event = Event::factory()->create([
            'case_id' => $case->id,
            'user_id' => $direccion->id,
            'created_by' => $direccion->id,
        ]);

        $this->actingAs($direccion)
            ->delete(route('events.destroy', $event))
            ->assertRedirect(route('cases.show', $case->id));
    }
}
