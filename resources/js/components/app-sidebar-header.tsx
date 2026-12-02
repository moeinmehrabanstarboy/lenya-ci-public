import { usePage } from '@inertiajs/react';

import { Breadcrumbs } from '@/components/breadcrumbs';
import WorkspaceSwitcher from '@/components/workspaces/core/WorkspaceSwitcher';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType, Tenancy } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { tenancy } = usePage<{ tenancy: Tenancy }>().props;

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="mr-auto min-w-0">
                <WorkspaceSwitcher
                    currentWorkspaceId={tenancy.currentWorkspaceId}
                    workspaces={tenancy.workspaces ?? []}
                />
            </div>
        </header>
    );
}
