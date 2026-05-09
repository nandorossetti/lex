<?php

namespace App\Http\Controllers\Cases;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use App\Services\Cases\CaseAccessGuard;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Reseteo de la contraseña de acceso de un expediente
 * `especialmente_protegido`.
 *
 * Reglas:
 *  - Sólo el rol `admin` puede invocar este endpoint.
 *  - Requiere `reason` (motivo) obligatorio que se persiste en
 *    `audit_logs.metadata` para trazabilidad.
 *  - Tras el reset, el caso queda sin hash → próximo acceso obliga a
 *    establecer una nueva contraseña (o el responsable la define en la
 *    siguiente edición). El unlock vigente de la sesión actual se
 *    invalida.
 */
class ResetAccessPasswordController extends Controller
{
    public function __construct(
        private readonly CaseAccessGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request, LegalCase $case): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($user->hasRole(UserRole::Admin->value), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $case->clearAccessPassword();
        $case->save();

        $this->guard->lock($case, $request);

        $this->audit->record(
            AuditAction::CaseAccessPasswordReset,
            $case,
            [],
            [],
            [
                'case_id' => $case->getKey(),
                'reason' => $validated['reason'],
            ],
            $user->getKey(),
        );

        return redirect()
            ->route('cases.unlock.show', $case)
            ->with('status', 'Contraseña reseteada. Establece una nueva al editar el expediente.');
    }
}
