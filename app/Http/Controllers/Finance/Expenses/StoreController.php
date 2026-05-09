<?php

namespace App\Http\Controllers\Finance\Expenses;

use App\Actions\Finance\RecordExpense;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Expenses\StoreExpenseRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreExpenseRequest $request, LegalCase $case, RecordExpense $action): RedirectResponse
    {
        $action($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Gasto registrado.');
    }
}
