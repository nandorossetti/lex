<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Services\Search\SearchServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autocomplete del topbar (Fase 8). Devuelve JSON ligero, máximo 5 por
 * categoría. El throttle (60,1) está aplicado en la ruta. Anti-enumeración:
 *  - Para clientes solo se devuelve `id` y `display_name` (no documento).
 *  - Para casos, número, título y datos públicos.
 *
 * El servicio aplica los mismos filtros de permisos que el endpoint HTML.
 */
class AutocompleteController extends Controller
{
    public function __construct(private readonly SearchServiceInterface $search) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        $term = trim((string) $request->string('q'));
        $results = $this->search->search($term, $user, 5);

        $clients = array_map(static fn (array $c): array => [
            'id' => $c['id'],
            'display_name' => $c['display_name'],
        ], $results->clients);

        return response()->json([
            'cases' => $results->cases,
            'clients' => $clients,
            'documents' => $results->documents,
            'communications' => $results->communications,
            'total' => $results->total(),
        ]);
    }
}
