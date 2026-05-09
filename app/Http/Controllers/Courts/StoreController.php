<?php

namespace App\Http\Controllers\Courts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courts\StoreCourtRequest;
use App\Models\Court;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreCourtRequest $request): RedirectResponse
    {
        Court::query()->create($request->validated());

        return redirect()
            ->route('courts.index')
            ->with('status', 'Juzgado creado correctamente.');
    }
}
