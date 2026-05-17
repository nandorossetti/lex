<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\LegalArea;
use App\Enums\LexnetMessageClass;
use App\Enums\LexnetNotificationStatus;
use App\Http\Controllers\Controller;
use App\Models\LexnetNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bandeja LexNET — listado paginado con filtros.
 *
 * El controlador devuelve solo los datos necesarios para el listado;
 * la show entrega los archivos y opciones de vinculación.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', LexnetNotification::class);

        $status = (string) $request->string('status');
        $messageClass = (string) $request->string('message_class');
        $search = trim((string) $request->string('q'));

        $query = LexnetNotification::query()
            ->with(['case:id,number,title', 'court:id,name', 'uploader:id,name'])
            ->withCount('files')
            ->orderByDesc('received_at')
            ->orderByDesc('id');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($messageClass !== '') {
            $query->where('message_class', $messageClass);
        }

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('lower(subject) like ?', [$like])
                    ->orWhereRaw('lower(court_name) like ?', [$like])
                    ->orWhereRaw('lower(procedure_number) like ?', [$like])
                    ->orWhereRaw('lower(nig) like ?', [$like])
                    ->orWhereRaw('lower(external_id) like ?', [$like]);
            });
        }

        $page = $query->paginate(20)->withQueryString();

        return Inertia::render('lexnet/index', [
            'filters' => [
                'status' => $status,
                'message_class' => $messageClass,
                'q' => $search,
            ],
            'options' => [
                'statuses' => array_map(
                    fn (LexnetNotificationStatus $s) => ['value' => $s->value, 'label' => $s->label()],
                    LexnetNotificationStatus::cases(),
                ),
                'message_classes' => array_map(
                    fn (LexnetMessageClass $c) => ['value' => $c->value, 'label' => $c->label()],
                    LexnetMessageClass::cases(),
                ),
            ],
            'notifications' => [
                'data' => $page->items(),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
            ],
            'permissions' => [
                'canUpload' => $request->user()?->can('lexnet.upload') === true,
                'canAcknowledge' => $request->user()?->can('lexnet.acknowledge') === true,
                'canLink' => $request->user()?->can('lexnet.link') === true,
                'canDelete' => $request->user()?->can('lexnet.delete') === true,
            ],
        ]);
    }
}
