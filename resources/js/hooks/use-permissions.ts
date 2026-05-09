import { usePage } from '@inertiajs/react';

import type { Auth, RoleName } from '@/types/auth';

type PageProps = {
    auth: Auth;
};

/**
 * Acceso a roles + permisos del usuario autenticado.
 *
 * Frontend nunca es la última fuente de verdad: el backend valida cada acción
 * via Policies. Este hook se usa solo para UX (ocultar/mostrar acciones).
 */
export function usePermissions() {
    const { auth } = usePage<PageProps>().props;

    const roles = auth?.roles ?? [];
    const permissions = auth?.permissions ?? [];

    const hasRole = (role: RoleName): boolean => roles.includes(role);

    const hasAnyRole = (...roleList: RoleName[]): boolean =>
        roleList.some((r) => roles.includes(r));

    const can = (permission: string): boolean =>
        permissions.includes(permission);

    const canAny = (...permissionList: string[]): boolean =>
        permissionList.some((p) => permissions.includes(p));

    const canAll = (...permissionList: string[]): boolean =>
        permissionList.every((p) => permissions.includes(p));

    return { roles, permissions, hasRole, hasAnyRole, can, canAny, canAll };
}
