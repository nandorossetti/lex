<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\LexnetMessageClass;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
    public function __invoke(Request $request, LexnetNotification $lexnet): Response
    {
        Gate::authorize('view', $lexnet);

        $lexnet->load([
            'case:id,number,title',
            'court:id,name,city',
            'uploader:id,name',
            'acknowledger:id,name',
            'linker:id,name',
            'files',
        ]);

        // Búsqueda parcial de expedientes para el selector de vinculación.
        // Solo expedientes que el usuario puede ver y no archivados.
        $assignableCases = LegalCase::query()
            ->whereNull('archived_at')
            ->when(
                ! $request->user()->can('cases.viewAll'),
                fn ($q) => $q->where('responsible_user_id', $request->user()->getKey()),
            )
            ->orderByDesc('opened_at')
            ->limit(50)
            ->get(['id', 'number', 'title']);

        return Inertia::render('lexnet/show', [
            'notification' => array_merge($lexnet->toArray(), [
                'message_class_label' => $lexnet->message_class instanceof LexnetMessageClass
                    ? $lexnet->message_class->label()
                    : null,
            ]),
            'assignable_cases' => $assignableCases,
            'permissions' => [
                'canAcknowledge' => $request->user()->can('lexnet.acknowledge'),
                'canLink' => $request->user()->can('lexnet.link'),
                'canDelete' => $request->user()->can('delete', $lexnet),
            ],
        ]);
    }
}
