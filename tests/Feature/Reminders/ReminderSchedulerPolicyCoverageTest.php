<?php

namespace Tests\Feature\Reminders;

use App\Enums\ReminderStatus;
use App\Models\Client;
use App\Models\Court;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura exhaustiva de ramas de `ReminderScheduler::syncFor()`:
 *  - política por defecto [30,15,7,3,1,0] sobre Event.
 *  - política declarada en reminder_policy.
 *  - override explícito como lista y como ['days_before' => ...].
 *  - override de usuario destinatario.
 *  - base date para Task (due_at) y Proceeding (trial_date a 09:00).
 *  - sin fecha base / sin destinatario → no genera reminders.
 *  - purga de pendientes huérfanos al cambiar/eliminar política.
 *  - preserva sent/failed/dismissed (rastro forense).
 */
class ReminderSchedulerPolicyCoverageTest extends TestCase
{
    use RefreshDatabase;

    private function scheduler(): ReminderScheduler
    {
        return app(ReminderScheduler::class);
    }

    public function test_default_policy_generates_six_reminders_for_event(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(40),
            'reminder_policy' => null,
        ]);

        $this->scheduler()->syncFor($event);

        $reminders = Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->get();

        // Política por defecto: 30/15/7/3/1/0 días antes.
        self::assertCount(6, $reminders);
        self::assertSame([$user->id], $reminders->pluck('user_id')->unique()->values()->all());

        $base = $event->starts_at;
        foreach ([30, 15, 7, 3, 1, 0] as $daysBefore) {
            $expected = $base->copy()->subDays($daysBefore)->toDateTimeString();
            self::assertTrue(
                $reminders->contains(fn (Reminder $r) => $r->fires_at->toDateTimeString() === $expected),
                "Falta reminder a {$daysBefore} días antes"
            );
        }
    }

    public function test_declared_event_policy_is_used(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(20),
            'reminder_policy' => ['days_before' => [10, 2]],
        ]);

        $this->scheduler()->syncFor($event);

        self::assertSame(2, Reminder::query()
            ->where('remindable_type', Event::class)
            ->where('remindable_id', $event->id)
            ->count());
    }

    public function test_override_policy_as_list(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(15),
            'reminder_policy' => ['days_before' => [10, 5, 1]],
        ]);

        // Override como lista simple sobreescribe la policy declarada.
        $this->scheduler()->syncFor($event, [4, 2]);

        self::assertSame(2, Reminder::query()
            ->where('remindable_id', $event->id)
            ->where('remindable_type', Event::class)
            ->count());
    }

    public function test_override_policy_as_days_before_map_and_dedup(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(15),
            'reminder_policy' => null,
        ]);

        // Duplicados deben colapsar a uno (array_unique).
        $this->scheduler()->syncFor($event, ['days_before' => [7, 7, 3]]);

        self::assertSame(2, Reminder::query()
            ->where('remindable_id', $event->id)
            ->where('remindable_type', Event::class)
            ->count());
    }

    public function test_user_id_override_is_respected(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $owner->id,
            'created_by' => $owner->id,
            'starts_at' => now()->addDays(5),
            'reminder_policy' => ['days_before' => [1]],
        ]);

        $this->scheduler()->syncFor($event, null, $other->id);

        $reminder = Reminder::query()
            ->where('remindable_id', $event->id)
            ->where('remindable_type', Event::class)
            ->firstOrFail();

        self::assertSame($other->id, (int) $reminder->user_id);
    }

    public function test_event_falls_back_to_creator_when_user_id_null(): void
    {
        $creator = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => null,
            'created_by' => $creator->id,
            'starts_at' => now()->addDays(3),
            'reminder_policy' => ['days_before' => [1]],
        ]);

        $this->scheduler()->syncFor($event);

        $reminder = Reminder::query()
            ->where('remindable_id', $event->id)
            ->where('remindable_type', Event::class)
            ->firstOrFail();

        self::assertSame($creator->id, (int) $reminder->user_id);
    }

    public function test_task_uses_due_at_as_base_and_assigned_to_as_recipient(): void
    {
        $assignee = User::factory()->create();
        $task = Task::factory()->create([
            'assigned_to' => $assignee->id,
            'created_by' => $assignee->id,
            'due_at' => now()->addDays(8),
        ]);

        $this->scheduler()->syncFor($task, ['days_before' => [7, 0]]);

        $reminders = Reminder::query()
            ->where('remindable_type', Task::class)
            ->where('remindable_id', $task->id)
            ->get();

        self::assertCount(2, $reminders);
        self::assertSame([$assignee->id], $reminders->pluck('user_id')->unique()->values()->all());
    }

    public function test_proceeding_uses_trial_date_at_nine_am(): void
    {
        $responsible = User::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible->id,
        ]);
        $court = Court::factory()->create();

        $proceeding = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => $court->id,
            'trial_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->scheduler()->syncFor($proceeding, ['days_before' => [0]]);

        $reminder = Reminder::query()
            ->where('remindable_type', Proceeding::class)
            ->where('remindable_id', $proceeding->id)
            ->firstOrFail();

        self::assertSame($responsible->id, (int) $reminder->user_id);
        self::assertSame('09:00:00', $reminder->fires_at->format('H:i:s'));
    }

    public function test_proceeding_without_trial_date_generates_nothing(): void
    {
        $responsible = User::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible->id,
        ]);

        $proceeding = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => Court::factory()->create()->id,
            'trial_date' => null,
        ]);

        $this->scheduler()->syncFor($proceeding);

        self::assertSame(0, Reminder::query()
            ->where('remindable_type', Proceeding::class)
            ->where('remindable_id', $proceeding->id)
            ->count());
    }

    public function test_proceeding_without_responsible_user_generates_nothing(): void
    {
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => null,
        ]);

        $proceeding = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => Court::factory()->create()->id,
            'trial_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->scheduler()->syncFor($proceeding);

        self::assertSame(0, Reminder::query()
            ->where('remindable_type', Proceeding::class)
            ->where('remindable_id', $proceeding->id)
            ->count());
    }

    // NOTA: el caso "Event sin destinatario" (resolveUserId == null para Event)
    // es inalcanzable en la práctica porque `events.created_by` es NOT NULL
    // (restrictOnDelete) y resolveUserId cae a created_by. La rama null real y
    // alcanzable es Proceeding sin responsible_user_id, cubierta arriba.

    public function test_changing_policy_purges_orphan_pending_but_keeps_sent(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'starts_at' => now()->addDays(30),
            'reminder_policy' => ['days_before' => [15, 7, 1]],
        ]);

        $this->scheduler()->syncFor($event);
        self::assertSame(3, Reminder::query()->where('remindable_id', $event->id)->count());

        // Marcamos uno como enviado: debe sobrevivir aunque salga de la policy.
        $sent = Reminder::query()
            ->where('remindable_id', $event->id)
            ->orderBy('fires_at')
            ->first();
        $sent->forceFill(['status' => ReminderStatus::Sent->value, 'sent_at' => now()])->save();

        // Nueva policy más corta: solo [1].
        $event->forceFill(['reminder_policy' => ['days_before' => [1]]])->save();
        $this->scheduler()->syncFor($event);

        $remaining = Reminder::query()->where('remindable_id', $event->id)->get();

        // El enviado se conserva como rastro forense + el pendiente nuevo [1].
        self::assertTrue($remaining->contains('id', $sent->id), 'El reminder enviado debe preservarse');
        self::assertTrue($remaining->contains(fn (Reminder $r) => $r->status === ReminderStatus::Pending));
    }

    public function test_removing_base_date_purges_all_pending(): void
    {
        $responsible = User::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible->id,
        ]);

        $proceeding = Proceeding::query()->create([
            'case_id' => $case->id,
            'court_id' => Court::factory()->create()->id,
            'trial_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->scheduler()->syncFor($proceeding, ['days_before' => [3, 0]]);
        self::assertSame(2, Reminder::query()->where('remindable_id', $proceeding->id)->count());

        // Sin trial_date → purga de TODOS los pendientes.
        $proceeding->forceFill(['trial_date' => null])->save();
        $this->scheduler()->syncFor($proceeding, ['days_before' => [3, 0]]);

        self::assertSame(0, Reminder::query()
            ->where('remindable_type', Proceeding::class)
            ->where('remindable_id', $proceeding->id)
            ->where('status', ReminderStatus::Pending->value)
            ->count());
    }
}
