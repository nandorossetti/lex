<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\Clients\DuplicateDetector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint AJAX para detectar duplicados antes de crear/editar un cliente.
 *
 * POST /clientes/comprobar-duplicado (rate-limited 30/min en routes/web.php)
 *
 * Devuelve siempre 200 con la forma:
 *   { "exact": null|{id, display_name}, "similar": [{id, display_name, score, reason, reasons}] }
 *
 * Por defensa contra enumeración masiva NO devolvemos document_number ni
 * document_type aunque haya match. El frontend solo necesita "ya existe un
 * cliente con este DNI" — basta con id+display_name.
 */
class DuplicateCheckController extends Controller
{
    public function __invoke(Request $request, DuplicateDetector $detector): JsonResponse
    {
        // Para llegar a este endpoint el usuario debe poder, al menos, crear o editar
        // clientes. Permisos refinados se gestionan por middleware en la ruta.
        $payload = $request->validate([
            'document_type' => ['nullable', 'string', 'max:20'],
            'document_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
            'surname' => ['nullable', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:200'],
        ]);

        // Si no hay nada accionable, devolvemos vacío sin tocar BD.
        $hasSignal = collect($payload)
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->isNotEmpty();

        if (! $hasSignal) {
            return response()->json([
                'exact' => null,
                'similar' => [],
            ]);
        }

        $exact = $detector->findExact(
            $payload['document_type'] ?? null,
            $payload['document_number'] ?? null,
        );

        $similar = $detector->findSimilar($payload)
            ->map(fn (array $row) => [
                'id' => $row['client']->id,
                'display_name' => $row['client']->display_name,
                'score' => round((float) $row['score'], 4),
                'reason' => $row['reason'],
                'reasons' => $row['reasons'],
            ])
            ->all();

        return response()->json([
            'exact' => $exact instanceof Client ? [
                'id' => $exact->id,
                'display_name' => $exact->display_name,
            ] : null,
            'similar' => $similar,
        ]);
    }
}
