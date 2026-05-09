import type { ReactNode } from 'react';

import { usePermissions } from '@/hooks/use-permissions';
import type { RoleName } from '@/types/auth';

type PermissionGateProps = {
    /** Mostrar children si el usuario tiene cualquiera de estos permisos. */
    permission?: string;
    permissionAny?: string[];
    permissionAll?: string[];
    /** Alternativa: por rol. */
    role?: RoleName;
    roleAny?: RoleName[];
    children: ReactNode;
    /** Qué mostrar cuando no tiene acceso. Por defecto, nada. */
    fallback?: ReactNode;
};

/**
 * Oculta children cuando el usuario no cumple los criterios.
 *
 * No es un control de seguridad: el backend siempre vuelve a validar.
 * Sirve para limpiar la UI y reducir clics inútiles.
 */
export function PermissionGate({
    permission,
    permissionAny,
    permissionAll,
    role,
    roleAny,
    children,
    fallback = null,
}: PermissionGateProps) {
    const { can, canAny, canAll, hasRole, hasAnyRole } = usePermissions();

    let allowed = true;

    if (permission !== undefined) {
        allowed = allowed && can(permission);
    }

    if (permissionAny !== undefined) {
        allowed = allowed && canAny(...permissionAny);
    }

    if (permissionAll !== undefined) {
        allowed = allowed && canAll(...permissionAll);
    }

    if (role !== undefined) {
        allowed = allowed && hasRole(role);
    }

    if (roleAny !== undefined) {
        allowed = allowed && hasAnyRole(...roleAny);
    }

    return <>{allowed ? children : fallback}</>;
}
