<?php

namespace App\Services\Cases;

use App\Models\LegalCase;
use Illuminate\Http\Request;

/**
 * Guard del expediente "especialmente protegido".
 *
 * Decisión de producto:
 *  - Cuando un expediente tiene `confidentiality_level = especialmente_protegido`,
 *    se requiere contraseña.
 *  - El desbloqueo dura sólo la "visita actual" → modelado como TTL de
 *    {@see self::TTL_SECONDS} segundos. Cada acceso al expediente
 *    refresca el contador (sliding window).
 *  - El estado se persiste en la sesión del usuario, NO en BD ni en
 *    cookies persistentes. Cierre de sesión = re-bloqueo automático.
 *
 * No es un control de seguridad single-source: backend siempre validará en
 * cada request. Este guard sólo decide si pasar al `show` o al `unlock`
 * intermedio.
 */
class CaseAccessGuard
{
    /** TTL en segundos del unlock por sesión (5 minutos). */
    public const TTL_SECONDS = 300;

    /** Clave bajo la que se almacena el array `[caseId => unixTs]`. */
    private const SESSION_KEY = 'unlocked_cases';

    /**
     * Comprueba si el expediente requiere ser desbloqueado por el usuario.
     *
     * Devuelve true cuando:
     *  - El expediente exige contraseña (`requiresAccessPassword`).
     *  - Tiene una contraseña establecida (`hasAccessPassword`).
     *  - La sesión actual NO contiene un unlock vigente para este caso.
     *
     * Si el expediente exige contraseña pero no tiene hash todavía
     * (caso edge: cambio de confidencialidad sin establecer password),
     * devuelve true igualmente — el flujo de unlock derivará a un
     * mensaje de "el admin debe resetear" o se bloquea hasta que el
     * responsable establezca una.
     */
    public function requiresUnlock(LegalCase $case, Request $request): bool
    {
        if (! $case->requiresAccessPassword()) {
            return false;
        }

        if (! $case->hasAccessPassword()) {
            // Edge case: nivel cambiado a "especialmente_protegido" sin
            // pasar por el form (ej. import). Se exige unlock para
            // forzar a establecer/resetear la password.
            return true;
        }

        return ! $this->isUnlocked($case, $request);
    }

    /** Marca el caso como desbloqueado en la sesión actual. */
    public function unlock(LegalCase $case, Request $request): void
    {
        $unlocked = $this->getMap($request);
        $unlocked[(string) $case->getKey()] = now()->getTimestamp();
        $request->session()->put(self::SESSION_KEY, $unlocked);
    }

    /** Quita explícitamente el unlock (usado al resetear contraseña). */
    public function lock(LegalCase $case, Request $request): void
    {
        $unlocked = $this->getMap($request);
        unset($unlocked[(string) $case->getKey()]);
        $request->session()->put(self::SESSION_KEY, $unlocked);
    }

    /** Refresca el TTL del unlock (sliding window) si está vigente. */
    public function touch(LegalCase $case, Request $request): void
    {
        if ($this->isUnlocked($case, $request)) {
            $this->unlock($case, $request);
        }
    }

    /**
     * Comprueba el estado de unlock con TTL.
     *
     * Limpia entradas expiradas de paso (housekeeping ligero).
     */
    public function isUnlocked(LegalCase $case, Request $request): bool
    {
        $unlocked = $this->getMap($request);
        $key = (string) $case->getKey();

        if (! isset($unlocked[$key])) {
            return false;
        }

        $unlockedAt = (int) $unlocked[$key];
        $age = now()->getTimestamp() - $unlockedAt;

        if ($age > self::TTL_SECONDS) {
            unset($unlocked[$key]);
            $request->session()->put(self::SESSION_KEY, $unlocked);

            return false;
        }

        return true;
    }

    /** @return array<string, int> */
    private function getMap(Request $request): array
    {
        $value = $request->session()->get(self::SESSION_KEY, []);

        return is_array($value) ? $value : [];
    }
}
