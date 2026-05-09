<?php

namespace App\Http\Controllers\Calendar;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $query = Event::query()
            ->with(['responsible', 'case.client'])
            ->where('starts_at', '>=', now()->subDays(7))
            ->orderBy('starts_at');

        // Filtro contextual: si no es admin/dirección, solo eventos donde es
        // responsable o creador, o eventos de casos a los que tiene acceso.
        $isPrivileged = $user !== null && $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);

        if (! $isPrivileged && $user !== null) {
            $uid = (int) $user->getKey();
            $query->where(function ($q) use ($uid) {
                $q->where('user_id', $uid)
                    ->orWhere('created_by', $uid)
                    ->orWhereHas('case', function ($qc) use ($uid) {
                        $qc->where('responsible_user_id', $uid);
                    });
            });
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('type', $type);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $events = $query->limit(200)->get()->map(function (Event $e) {
            return [
                'id' => $e->id,
                'type' => $e->type instanceof EventType ? $e->type->value : (string) $e->type,
                'type_label' => $e->type instanceof EventType ? $e->type->label() : (string) $e->type,
                'title' => $e->title,
                'starts_at' => optional($e->starts_at)->toIso8601String(),
                'ends_at' => optional($e->ends_at)->toIso8601String(),
                'status' => $e->status instanceof EventStatus ? $e->status->value : (string) $e->status,
                'status_label' => $e->status instanceof EventStatus ? $e->status->label() : (string) $e->status,
                'location' => $e->location,
                'meeting_url' => $e->meeting_url,
                'case' => $e->case ? [
                    'id' => $e->case->id,
                    'number' => $e->case->number,
                    'title' => $e->case->title,
                ] : null,
                'responsible' => $e->responsible ? [
                    'id' => $e->responsible->id,
                    'name' => $e->responsible->name,
                ] : null,
            ];
        })->all();

        return Inertia::render('calendar/index', [
            'events' => $events,
            'filters' => [
                'type' => $request->string('type')->toString() ?: null,
                'status' => $request->string('status')->toString() ?: null,
            ],
            'options' => [
                'event_types' => array_map(
                    fn (EventType $t) => ['value' => $t->value, 'label' => $t->label()],
                    EventType::cases(),
                ),
                'event_statuses' => array_map(
                    fn (EventStatus $s) => ['value' => $s->value, 'label' => $s->label()],
                    EventStatus::cases(),
                ),
            ],
        ]);
    }
}
