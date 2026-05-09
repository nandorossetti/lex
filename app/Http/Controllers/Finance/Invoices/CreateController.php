<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CreateController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('create', Invoice::class);

        return Inertia::render('invoices/create', [
            'defaults' => [
                'tax_rates' => [0, 4, 10, 21],
                'withholding_rates' => [0, 7, 15, 19],
            ],
        ]);
    }
}
