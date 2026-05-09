<?php

namespace App\Http\Controllers\Imports;

use App\Http\Controllers\Controller;
use App\Models\Import;
use App\Models\ImportRow;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Preview de una importación: filas validadas, errores e identificación de
 * duplicados. El usuario decide si ejecuta o no la creación final.
 */
class ShowController extends Controller
{
    public function __invoke(Request $request, Import $import): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('settings.manage'), 403);

        $rows = ImportRow::query()
            ->where('import_id', $import->id)
            ->orderBy('row_number')
            ->limit(500)
            ->get()
            ->map(fn (ImportRow $r) => [
                'id' => $r->id,
                'row_number' => $r->row_number,
                'status' => $r->status,
                'raw_data' => $r->raw_data,
                'normalized_data' => $r->normalized_data,
                'errors' => $r->errors,
                'created_entity_type' => $r->created_entity_type,
                'created_entity_id' => $r->created_entity_id,
            ])
            ->all();

        return Inertia::render('imports/show', [
            'import' => [
                'id' => $import->id,
                'type' => $import->type,
                'filename' => $import->filename,
                'status' => $import->status,
                'total_rows' => (int) $import->total_rows,
                'valid_rows' => (int) $import->valid_rows,
                'error_rows' => (int) $import->error_rows,
                'created_at' => optional($import->created_at)->toIso8601String(),
            ],
            'rows' => $rows,
        ]);
    }
}
