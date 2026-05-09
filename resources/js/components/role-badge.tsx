import { Badge } from '@/components/ui/badge';
import type { RoleName } from '@/types/auth';

const ROLE_LABELS: Record<RoleName, string> = {
    admin: 'Administrador',
    direccion: 'Dirección',
    abogado: 'Abogado',
    administrativo: 'Administrativo',
    contabilidad: 'Contabilidad',
    colaborador_externo: 'Colaborador externo',
    solo_lectura: 'Solo lectura',
};

const ROLE_VARIANTS: Record<
    RoleName,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    admin: 'destructive',
    direccion: 'default',
    abogado: 'default',
    administrativo: 'secondary',
    contabilidad: 'secondary',
    colaborador_externo: 'outline',
    solo_lectura: 'outline',
};

export function RoleBadge({ role }: { role: RoleName | string }) {
    const known = ROLE_LABELS[role as RoleName];

    return (
        <Badge variant={ROLE_VARIANTS[role as RoleName] ?? 'outline'}>
            {known ?? role}
        </Badge>
    );
}
