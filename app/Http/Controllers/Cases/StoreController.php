<?php

namespace App\Http\Controllers\Cases;

use App\Actions\Cases\CreateCase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cases\StoreCaseRequest;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreCaseRequest $request, CreateCase $createCase): RedirectResponse
    {
        $case = $createCase($request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Expediente creado: '.$case->number);
    }
}
