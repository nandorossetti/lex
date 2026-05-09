<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', Invoice::class);

        $query = Invoice::query()
            ->with(['client', 'case'])
            ->latest('issued_at')
            ->latest('id');

        $status = $request->query('status');
        if (is_string($status) && in_array($status, InvoiceStatus::values(), true)) {
            $query->where('status', $status);
        }

        if (($q = $request->query('q')) && is_string($q) && trim($q) !== '') {
            $query->where(function ($w) use ($q): void {
                $w->where('invoice_number', 'ilike', '%'.$q.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'ilike', '%'.$q.'%')
                        ->orWhere('surname', 'ilike', '%'.$q.'%')
                        ->orWhere('business_name', 'ilike', '%'.$q.'%'));
            });
        }

        $invoices = $query->paginate(20)->withQueryString();

        $user = $request->user();

        return Inertia::render('invoices/index', [
            'invoices' => $invoices->through(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'status' => $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status,
                'issued_at' => optional($invoice->issued_at)->toDateString(),
                'total_amount' => (string) $invoice->total_amount,
                'client' => $invoice->client ? [
                    'id' => $invoice->client->id,
                    'display_name' => $invoice->client->display_name,
                ] : null,
                'case' => $invoice->case ? [
                    'id' => $invoice->case->id,
                    'number' => $invoice->case->number,
                ] : null,
            ]),
            'filters' => [
                'q' => is_string($q ?? null) ? (string) $q : '',
                'status' => is_string($status ?? null) ? (string) $status : '',
            ],
            'options' => [
                'statuses' => array_map(fn (InvoiceStatus $s) => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ], InvoiceStatus::cases()),
            ],
            'permissions' => [
                'canCreate' => $user !== null && $user->can('create', Invoice::class),
            ],
        ]);
    }
}
