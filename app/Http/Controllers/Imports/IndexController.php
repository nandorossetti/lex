<?php

namespace App\Http\Controllers\Imports;

use App\Http\Controllers\Controller;
use App\Models\Import;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Listado de importaciones (Fase 9 / CLAUDE.md sec. 16).
 *
 * Solo `settings.manage` (admin). El middleware ya lo asegura en la ruta;
 * el controller mantiene el chequeo a modo de defensa en profundidad.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('settings.manage'), 403);

        $imports = Import::query()
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Import $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'filename' => $i->filename,
                'status' => $i->status,
                'total_rows' => (int) $i->total_rows,
                'valid_rows' => (int) $i->valid_rows,
                'error_rows' => (int) $i->error_rows,
                'uploaded_by' => $i->uploaded_by,
                'created_at' => optional($i->created_at)->toIso8601String(),
            ])
            ->all();

        return Inertia::render('imports/index', [
            'imports' => $imports,
        ]);
    }
}
