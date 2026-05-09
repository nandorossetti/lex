<?php

namespace Tests\Feature\Communications;

use App\Enums\CommunicationType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Ventana de edición (Fase 5).
 *
 *  - El creador puede editar su comunicación dentro de la ventana
 *    `lex.communications.edit_window_hours` (default 24h).
 *  - Pasada la ventana, el creador NO puede editar (403).
 *  - admin/dirección pueden editar siempre.
 *  - La ventana es configurable.
 */
class CommunicationEditWindowTest extends TestCase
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

    public function test_creator_can_edit_within_window(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'type' => CommunicationType::Llamada->value,
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com), [
                'subject' => 'Asunto editado',
            ])
            ->assertRedirect();

        $com->refresh();
        self::assertSame('Asunto editado', $com->subject);
    }

    public function test_creator_cannot_edit_after_window(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        // Carbon test: creamos hace 30h (>24h por defecto).
        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
        ]);
        // Forzamos created_at fuera de la ventana sin disparar timestamps.
        Communication::query()
            ->where('id', $com->id)
            ->update([
                'created_at' => now()->subHours(30),
                'updated_at' => now()->subHours(30),
            ]);

        $this->actingAs($abogado)
            ->put(route('communications.update', $com->id), [
                'subject' => 'No deberían dejarme',
            ])
            ->assertForbidden();

        self::assertNotSame('No deberían dejarme', $com->fresh()->subject);
    }

    public function test_admin_can_edit_after_window(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'subject' => 'Original',
        ]);
        Communication::query()
            ->where('id', $com->id)
            ->update([
                'created_at' => now()->subDays(7),
                'updated_at' => now()->subDays(7),
            ]);

        $this->actingAs($admin)
            ->put(route('communications.update', $com->id), [
                'subject' => 'Editado por admin',
            ])
            ->assertRedirect();

        self::assertSame('Editado por admin', $com->fresh()->subject);
    }

    public function test_window_is_configurable(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->caseFor($abogado);

        config(['lex.communications.edit_window_hours' => 1]);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
            'subject' => 'Original',
        ]);

        // 90 min después: fuera de la ventana de 1h.
        Carbon::setTestNow(now()->addMinutes(90));

        try {
            $this->actingAs($abogado)
                ->put(route('communications.update', $com->id), [
                    'subject' => 'rechazado por ventana custom',
                ])
                ->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }
}
