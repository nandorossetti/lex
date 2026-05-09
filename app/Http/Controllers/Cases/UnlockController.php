<?php

namespace App\Http\Controllers\Cases;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use App\Services\Cases\CaseAccessGuard;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pantalla intermedia para introducir la contraseña de un expediente
 * `especialmente_protegido`.
 *
 * Reglas:
 *  - Sólo accesible a usuarios que YA pasarían la `Gate::view` del caso.
 *    Sin viewSensitive, este endpoint devuelve 403 igual que la show.
 *  - Si el caso no requiere contraseña (confidencialidad inferior),
 *    redirige directamente a la show — evita confundir al usuario.
 *  - Cada intento fallido se audita (`case.access_unlock_failed`).
 *  - Cada éxito se audita (`case.access_unlocked`).
 *  - Caso edge: el caso es especialmente_protegido pero no tiene
 *    contraseña aún (cambio sin migración). Mostramos la pantalla con un
 *    aviso para que el admin establezca/resetee.
 */
class UnlockController extends Controller
{
    public function __construct(
        private readonly CaseAccessGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request, LegalCase $case): Response|RedirectResponse
    {
        Gate::authorize('view', $case);

        // Si no requiere contraseña, vuelve a la show sin más.
        if (! $case->requiresAccessPassword()) {
            return redirect()->route('cases.show', $case);
        }

        // Si ya está desbloqueado, igual: nada que hacer aquí.
        if ($this->guard->isUnlocked($case, $request)) {
            return redirect()->route('cases.show', $case);
        }

        return Inertia::render('cases/unlock', [
            'case' => [
                'id' => $case->id,
                'number' => (string) $case->number,
                'title' => (string) $case->title,
            ],
            'hasPassword' => $case->hasAccessPassword(),
            'canReset' => $request->user()?->hasRole('admin') === true,
        ]);
    }

    public function unlock(Request $request, LegalCase $case): RedirectResponse
    {
        Gate::authorize('view', $case);

        if (! $case->requiresAccessPassword()) {
            return redirect()->route('cases.show', $case);
        }

        $validated = $request->validate([
            'access_password' => ['required', 'string', 'max:255'],
        ]);

        $ok = $case->verifyAccessPassword($validated['access_password']);

        if (! $ok) {
            $this->audit->record(
                AuditAction::CaseAccessUnlockFailed,
                $case,
                [],
                [],
                ['case_id' => $case->getKey()],
                $request->user()?->getKey(),
            );

            return back()
                ->withErrors(['access_password' => 'La contraseña no es correcta.'])
                ->withInput($request->only([])); // nunca persistimos la password en old()
        }

        $this->guard->unlock($case, $request);

        $this->audit->record(
            AuditAction::CaseAccessUnlocked,
            $case,
            [],
            [],
            ['case_id' => $case->getKey()],
            $request->user()?->getKey(),
        );

        return redirect()->route('cases.show', $case);
    }
}
