<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Devuelve un combo ligero de clientes para combobox del frontend.
 *
 * Anti-enumeración:
 *  - Requiere término de búsqueda con al menos 2 caracteres.
 *  - Trunca el `document_number` a los 4 últimos caracteres.
 *  - Limita a 20 resultados.
 *  - Rate limit declarado en la ruta.
 */
class AutocompleteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Client::class);

        $term = trim((string) $request->string('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $clients = Client::query()
            ->search($term)
            ->orderBy('id', 'desc')
            ->limit(20)
            ->get();

        return response()->json(
            $clients->map(function (Client $c): array {
                $doc = (string) ($c->document_number ?? '');
                $masked = $doc === ''
                    ? null
                    : str_repeat('•', max(0, mb_strlen($doc) - 4)).mb_substr($doc, -4);

                return [
                    'id' => $c->id,
                    'display_name' => $c->display_name,
                    'document_number_redacted' => $masked,
                ];
            })->all()
        );
    }
}
