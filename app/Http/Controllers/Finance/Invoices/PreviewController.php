<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Invoices\PreviewInvoiceRequest;
use App\Services\Finance\InvoiceTotalsCalculator;
use Illuminate\Http\JsonResponse;

/**
 * Calcula los totales de una factura sin persistirla. Lo invoca el editor
 * de líneas en el frontend para mostrar el preview en vivo.
 */
class PreviewController extends Controller
{
    public function __invoke(PreviewInvoiceRequest $request, InvoiceTotalsCalculator $calculator): JsonResponse
    {
        /** @var array<int, array<string, mixed>> $lines */
        $lines = (array) $request->validated()['lines'];

        $totals = $calculator->calculate($lines);

        return response()->json($totals->toArray());
    }
}
