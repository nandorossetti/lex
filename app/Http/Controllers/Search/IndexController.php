<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Services\Search\SearchServiceInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buscador global (Fase 8 / CLAUDE.md sec. 13).
 *
 * Renderiza una página Inertia con resultados agrupados por categoría. La
 * filtración por permisos la hace `SearchServiceInterface` ANTES de que el
 * controller construya la respuesta — el frontend no se usa para ocultar
 * datos sensibles.
 */
class IndexController extends Controller
{
    public function __construct(private readonly SearchServiceInterface $search) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $term = (string) $request->string('q');
        $results = $user !== null
            ? $this->search->search($term, $user, 20)
            : null;

        return Inertia::render('search/index', [
            'filters' => [
                'q' => $term,
            ],
            'results' => $results?->toArray() ?? [
                'cases' => [],
                'clients' => [],
                'documents' => [],
                'communications' => [],
                'total' => 0,
            ],
        ]);
    }
}
