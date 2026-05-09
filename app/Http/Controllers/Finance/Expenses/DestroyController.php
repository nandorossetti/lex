<?php

namespace App\Http\Controllers\Finance\Expenses;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Expense $expense): RedirectResponse
    {
        Gate::authorize('delete', $expense);

        $caseId = $expense->case_id;
        $expense->delete();

        return redirect()
            ->route('cases.show', $caseId)
            ->with('status', 'Gasto eliminado.');
    }
}
