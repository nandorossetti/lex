<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $caseId = $event->case_id;
        $event->delete();

        $back = $caseId
            ? route('cases.show', $caseId)
            : route('calendar.index');

        return redirect($back)->with('status', 'Evento eliminado.');
    }
}
