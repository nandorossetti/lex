<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\AuditAction;
use App\Enums\LexnetNotificationStatus;
use App\Http\Controllers\Controller;
use App\Models\LexnetNotification;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ArchiveController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LexnetNotification $lexnet): RedirectResponse
    {
        Gate::authorize('archive', $lexnet);

        $previous = $lexnet->status?->value;

        $lexnet->update([
            'status' => LexnetNotificationStatus::Archivada->value,
        ]);

        $this->audit->record(
            AuditAction::LexnetArchived,
            $lexnet,
            ['status' => $previous],
            ['status' => LexnetNotificationStatus::Archivada->value],
            ['lexnet_id' => $lexnet->id],
            $request->user()->getKey(),
        );

        return back()->with('status', 'Notificación archivada.');
    }
}
