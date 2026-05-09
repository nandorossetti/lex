<?php

namespace App\Http\Controllers\Events;

use App\Actions\Calendar\CreateEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\StoreEventRequest;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreEventRequest $request, CreateEvent $create): RedirectResponse
    {
        $event = $create($request->validated(), $request->user());

        $back = $event->case_id
            ? route('cases.show', $event->case_id)
            : route('calendar.index');

        return redirect($back)->with('status', 'Evento programado.');
    }
}
