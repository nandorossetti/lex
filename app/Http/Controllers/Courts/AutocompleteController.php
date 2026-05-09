<?php

namespace App\Http\Controllers\Courts;

use App\Enums\Jurisdiction;
use App\Http\Controllers\Controller;
use App\Models\Court;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Devuelve un JSON ligero para combobox de juzgados (autocompletar). El
 * endpoint sólo devuelve datos públicos (catálogo) y respeta el rate limit
 * declarado en la ruta.
 */
class AutocompleteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Court::class);

        $term = trim((string) $request->string('q'));

        $courts = Court::query()
            ->search($term)
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'jurisdiction', 'city']);

        return response()->json(
            $courts->map(fn (Court $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'jurisdiction' => $c->jurisdiction instanceof Jurisdiction
                    ? $c->jurisdiction->value
                    : $c->jurisdiction,
                'city' => $c->city,
            ])->all()
        );
    }
}
