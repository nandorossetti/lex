<?php

namespace Tests\Feature\Calendar;

use App\Enums\EventType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Court;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Listener que reacciona a `ProceedingTrialDateChanged`:
 *  - Cuando aparece un trial_date nuevo, crea un Event tipo=juicio en agenda
 *    a las 09:00 del día con `case_id` del procedimiento y `user_id =
 *    case.responsible_user_id`.
 *  - Cuando trial_date cambia, actualiza el evento existente (no crea otro).
 *  - Reminders se resync automáticamente al actualizar el evento.
 */
class ProceedingTrialDateCreatesEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function caseWithResponsible(): array
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $abogado->id,
        ]);

        return [$case, $abogado];
    }

    public function test_setting_trial_date_creates_event(): void
    {
        [$case, $abogado] = $this->caseWithResponsible();
        $court = Court::factory()->create();

        $proc = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'jurisdiction' => null,
            'trial_date' => null,
        ]);

        // Asignamos trial_date después para disparar el listener via
        // ProceedingTrialDateChanged.
        $trialDate = now()->addMonth()->startOfDay();
        $proc->update(['trial_date' => $trialDate->toDateString()]);

        $events = Event::query()
            ->where('case_id', $case->id)
            ->where('type', EventType::Juicio->value)
            ->get();

        self::assertCount(1, $events, 'Debería crearse 1 evento de tipo juicio');

        $event = $events->first();
        self::assertSame($abogado->id, (int) $event->user_id);
        // 09:00 hora local.
        self::assertSame('09:00', $event->starts_at->format('H:i'));
        self::assertSame($trialDate->format('Y-m-d'), $event->starts_at->format('Y-m-d'));
    }

    public function test_changing_trial_date_updates_same_event(): void
    {
        [$case] = $this->caseWithResponsible();
        $court = Court::factory()->create();

        $proc = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'trial_date' => now()->addMonth()->toDateString(),
        ]);

        // Trigger inicial via update (booted hook listens en updated, no created).
        $proc->update(['trial_date' => now()->addMonth()->toDateString()]);

        $eventsAfterFirst = Event::query()
            ->where('case_id', $case->id)
            ->where('type', EventType::Juicio->value)
            ->count();

        $newTrial = now()->addMonths(2)->startOfDay();
        $proc->update(['trial_date' => $newTrial->toDateString()]);

        $eventsAfterSecond = Event::query()
            ->where('case_id', $case->id)
            ->where('type', EventType::Juicio->value)
            ->get();

        self::assertCount(1, $eventsAfterSecond,
            'No debe crearse un segundo evento al cambiar trial_date');

        self::assertSame(
            $newTrial->format('Y-m-d'),
            $eventsAfterSecond->first()->starts_at->format('Y-m-d'),
        );

        // Reminders resync: deben existir reminders para el nuevo starts_at.
        $reminderCount = $eventsAfterSecond->first()->reminders()->count();
        self::assertGreaterThan(0, $reminderCount);
    }
}
