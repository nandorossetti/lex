<?php

namespace App\Http\Controllers\Courts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courts\UpdateCourtRequest;
use App\Models\Court;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateCourtRequest $request, Court $court): RedirectResponse
    {
        $court->fill($request->validated());
        if ($court->isDirty()) {
            $court->save();
        }

        return redirect()
            ->route('courts.index')
            ->with('status', 'Juzgado actualizado correctamente.');
    }
}
