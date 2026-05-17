<?php

namespace Tests\Feature\Notifications;

use App\Enums\ReminderStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Notifications\IndexController;
use App\Jobs\DispatchDueRemindersJob;
use App\Models\Event;
use App\Models\Reminder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Bandeja de notificaciones (campana del topbar):
 *  - index lista solo las del usuario autenticado, máx 50, más recientes.
 *  - markRead marca como leída SOLO notificaciones propias.
 *  - markRead sobre notificación ajena → 404 (no fuga de datos).
 *  - markRead sin auth → redirección a login (middleware).
 */
class NotificationsControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function abogado(): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Abogado->value);

        return $u;
    }

    private function notifyUser(User $user): Reminder
    {
        $event = Event::factory()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
        ]);

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'fires_at' => now()->subMinute(),
            'status' => ReminderStatus::Pending->value,
            'payload' => ['title' => 'Aviso de prueba'],
        ]);

        (new DispatchDueRemindersJob)->handle();

        return $reminder;
    }

    /**
     * BUG conocido (ver reporte): la página React `notifications/index` no
     * existe; el render HTML de Inertia lanza "page component does not exist".
     * Cubrimos la LÓGICA del controlador invocándolo directamente y leyendo
     * los props de la Inertia\Response, sin depender del componente ausente.
     */
    private function indexProps(User $user): array
    {
        $request = Request::create(route('notifications.index'), 'GET', [], [], [], [
            'HTTP_X_INERTIA' => 'true',
        ]);
        $request->setUserResolver(fn () => $user);

        $response = (new IndexController)($request);
        $jsonResponse = $response->toResponse($request);
        $page = json_decode($jsonResponse->getContent(), true);

        return $page['props'];
    }

    public function test_index_lists_only_own_notifications(): void
    {
        $me = $this->abogado();
        $other = $this->abogado();

        $this->notifyUser($me);
        $this->notifyUser($other);

        $props = $this->indexProps($me);

        self::assertCount(1, $props['notifications']);
        self::assertSame('Aviso de prueba', $props['notifications'][0]['data']['title']);
        self::assertNull($props['notifications'][0]['read_at']);
    }

    public function test_index_renders_empty_for_user_without_notifications(): void
    {
        $me = $this->abogado();

        $props = $this->indexProps($me);

        self::assertCount(0, $props['notifications']);
    }

    public function test_mark_read_marks_own_notification(): void
    {
        $me = $this->abogado();
        $this->notifyUser($me);

        $notification = $me->notifications()->firstOrFail();
        self::assertNull($notification->read_at);

        $this->actingAs($me)
            ->post(route('notifications.markRead', $notification->id))
            ->assertRedirect();

        self::assertNotNull($me->notifications()->firstOrFail()->read_at);
    }

    public function test_mark_read_on_foreign_notification_returns_404(): void
    {
        $me = $this->abogado();
        $other = $this->abogado();
        $this->notifyUser($other);

        $foreign = $other->notifications()->firstOrFail();

        $this->actingAs($me)
            ->post(route('notifications.markRead', $foreign->id))
            ->assertNotFound();

        // No se ha marcado como leída.
        self::assertNull($other->notifications()->firstOrFail()->read_at);
    }

    public function test_mark_read_unknown_uuid_returns_404(): void
    {
        $me = $this->abogado();

        $this->actingAs($me)
            ->post(route('notifications.markRead', (string) Str::uuid()))
            ->assertNotFound();
    }

    public function test_guest_cannot_access_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }
}
