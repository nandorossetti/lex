import { Link } from '@inertiajs/react';
import {
    Banknote,
    BookOpen,
    CalendarDays,
    ClipboardList,
    Gavel,
    Inbox,
    Landmark,
    LayoutGrid,
    Mail,
    Search,
    Settings,
    ShieldCheck,
    Upload,
    UserCog,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import type { NavItem, RoleName } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Clientes',
        href: '/clientes',
        icon: Users,
        permission: 'clients.viewAny',
    },
    {
        title: 'Expedientes',
        href: '/expedientes',
        icon: Gavel,
        permission: 'cases.viewAny',
    },
    {
        title: 'Juzgados',
        href: '/juzgados',
        icon: Landmark,
        roleAny: ['admin', 'direccion', 'administrativo', 'abogado'],
    },
    {
        title: 'Agenda',
        href: '/agenda',
        icon: CalendarDays,
    },
    {
        title: 'Finanzas',
        href: '/finanzas',
        icon: Banknote,
    },
    {
        title: 'Búsqueda',
        href: '/buscar',
        icon: Search,
    },
    {
        title: 'Email',
        href: '/email',
        icon: Mail,
        permission: 'email.use',
    },
    {
        title: 'LexNET',
        href: '/lexnet',
        icon: Inbox,
        permission: 'lexnet.view',
    },
    {
        title: 'Importaciones',
        href: '/importaciones',
        icon: Upload,
        permission: 'settings.manage',
    },
    {
        title: 'Seguridad',
        href: '/configuracion/seguridad',
        icon: ShieldCheck,
    },
    {
        title: 'Usuarios',
        href: '/configuracion/usuarios',
        icon: UserCog,
        permission: 'users.manage',
    },
    {
        title: 'Auditoría',
        href: '/configuracion/auditoria',
        icon: ClipboardList,
        permission: 'audit.view',
    },
    {
        title: 'Configuración',
        href: '/settings/profile',
        icon: Settings,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Laravel Starter Kit',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { can, hasAnyRole } = usePermissions();

    const visibleItems = mainNavItems.filter((item) => {
        if (item.permission && !can(item.permission)) {
            return false;
        }

        if (item.roleAny && !hasAnyRole(...(item.roleAny as RoleName[]))) {
            return false;
        }

        return true;
    });

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={visibleItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
