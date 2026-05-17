<?php

namespace App\Http\Controllers\Email;

use App\Enums\EmailMessageStatus;
use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bandeja interna de emails de TODAS las cuentas del usuario.
 * Filtros: cuenta, estado, búsqueda libre.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user()?->can('email.use'), 403);

        $accountId = $request->integer('account_id');
        $status = (string) $request->string('status');
        $search = trim((string) $request->string('q'));

        $query = EmailMessage::query()
            ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->getKey()))
            ->with(['account:id,label,email', 'case:id,number,title'])
            ->orderByDesc('received_at')
            ->orderByDesc('id');

        if ($accountId > 0) {
            $query->where('email_account_id', $accountId);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('lower(subject) like ?', [$like])
                    ->orWhereRaw('lower(from_email) like ?', [$like])
                    ->orWhereRaw('lower(from_name) like ?', [$like]);
            });
        }

        $page = $query->paginate(25)->withQueryString();

        $accounts = $request->user()->emailAccounts()
            ->orderBy('label')
            ->get(['id', 'label', 'email']);

        return Inertia::render('email/index', [
            'filters' => [
                'account_id' => $accountId > 0 ? $accountId : null,
                'status' => $status,
                'q' => $search,
            ],
            'options' => [
                'statuses' => array_map(
                    fn (EmailMessageStatus $s) => ['value' => $s->value, 'label' => $s->label()],
                    EmailMessageStatus::cases(),
                ),
                'accounts' => $accounts,
            ],
            'messages' => [
                'data' => $page->items(),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
            ],
        ]);
    }
}
