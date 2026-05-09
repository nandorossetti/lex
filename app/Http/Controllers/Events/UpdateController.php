<?php

namespace App\Http\Controllers\Events;

use App\Actions\Calendar\UpdateEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateEventRequest $request, Event $event, UpdateEvent $update): RedirectResponse
    {
        $update($event, $request->validated());

        $back = $event->case_id
            ? route('cases.show', $event->case_id)
            : route('calendar.index');

        return redirect($back)->with('status', 'Evento actualizado.');
    }
}
