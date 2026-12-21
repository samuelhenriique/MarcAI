import { Breadcrumbs } from '@/components/breadcrumbs';
import { usePage } from '@inertiajs/react';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { negocio } = usePage().props.auth;
    return (
        <header className="flex h-16 shrink-0 items-center justify-between gap-2 border-b bg-card px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <span className="hidden max-w-[40%] truncate text-sm font-semibold sm:block">
                {negocio?.nome}
            </span>
        </header>
    );
}
