import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarOff,
    ExternalLink,
    LayoutGrid,
    Tag,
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
import { dashboard } from '@/routes';
import { index as agenda } from '@/routes/agenda';
import { index as bloqueios } from '@/routes/bloqueios';
import { index as profissionais } from '@/routes/profissionais';
import * as publico from '@/routes/publico';
import { index as servicos } from '@/routes/servicos';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Início',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Agenda',
        href: agenda(),
        icon: CalendarDays,
    },
    {
        title: 'Serviços',
        href: servicos(),
        icon: Tag,
    },
    {
        title: 'Profissionais',
        href: profissionais(),
        icon: Users,
    },
    {
        title: 'Bloqueios',
        href: bloqueios(),
        icon: CalendarOff,
    },
];

export function AppSidebar() {
    const { negocio } = usePage().props.auth;

    // A página que o dono divulga para os clientes
    const footerNavItems: NavItem[] = negocio
        ? [
              {
                  title: 'Página pública',
                  href: publico.show.url(negocio.slug),
                  icon: ExternalLink,
              },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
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
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
