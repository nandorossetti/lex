<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $request->user()?->can('viewAudit') === true ?: abort(403);

        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('entity_type'), fn ($q) => $q->where('entity_type', $request->string('entity_type')))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->string('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->string('to')))
            ->latest('created_at')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('settings/audit/index', [
            'logs' => $logs,
            'action_labels' => collect(AuditAction::cases())->mapWithKeys(
                fn (AuditAction $a) => [$a->value => $a->label()],
            ),
            'filters' => $request->only(['action', 'user_id', 'entity_type', 'from', 'to']),
        ]);
    }
}
