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

/**
 * Marca una notificación como acuse recibido. No es un acuse
 * "oficial" frente a LexNET — el oficial se da en el portal con
 * certificado digital. Aquí trazamos que el despacho ya ha leído y
 * tomado nota de la notificación.
 */
class AcknowledgeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LexnetNotification $lexnet): RedirectResponse
    {
        Gate::authorize('acknowledge', $lexnet);

        if ($lexnet->status === LexnetNotificationStatus::Pendiente) {
            $lexnet->update([
                'status' => LexnetNotificationStatus::AcuseRecibido->value,
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()->getKey(),
            ]);

            $this->audit->record(
                AuditAction::LexnetAcknowledged,
                $lexnet,
                [],
                ['status' => LexnetNotificationStatus::AcuseRecibido->value],
                ['lexnet_id' => $lexnet->id],
                $request->user()->getKey(),
            );
        }

        return back()->with('status', 'Acuse registrado.');
    }
}
