import { Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    ClipboardList,
    Check,
    ChevronsUpDown,
    FolderGit2,
    LayoutGrid,
    Megaphone,
    Sparkles,
    Trophy,
} from 'lucide-react';

import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import { normalizeLocale, translate } from '@/lib/locale';
import type { NavItem, Tenancy } from '@/types';

export function AppSidebar() {
    const { tenancy, growth, locale: localePreference } = usePage<{
        tenancy: Tenancy;
        growth: { isPlatformAdmin: boolean };
        locale?: string;
    }>().props;
    const locale = normalizeLocale(localePreference);
    const navItems: NavItem[] = [
        {
            title: translate(locale, 'header.dashboard'),
            href: dashboard(),
            icon: LayoutGrid,
        },
        { title: 'Lenya Club', href: '/club', icon: Sparkles },
        {
            title: translate(locale, 'navigation.adminMissions'),
            href: '/missions',
            icon: Trophy,
        },
        ...(growth.isPlatformAdmin
            ? [
                  {
                      title: translate(locale, 'navigation.adminMissionManagement'),
                      href: '/admin/growth/missions',
                      icon: ClipboardList,
                  },
                  {
                      title: translate(locale, 'navigation.adminClubManagement'),
                      href: '/admin/growth/club',
                      icon: Sparkles,
                  },
                  {
                      title: translate(locale, 'navigation.adminGrowth'),
                      href: '/admin/growth',
                      icon: Megaphone,
                  },
              ]
            : []),
    ];
    const footerNavItems: NavItem[] = [
        {
            title: translate(locale, 'contextualHelp.learningCenter'),
            href: '/docs',
            icon: BookOpen,
        },
        {
            title: translate(locale, 'header.projectRepository'),
            href: 'https://github.com/moeinmehrabanstarboy/lenya-ci-public',
            icon: FolderGit2,
        },
    ];

    const currentTenant = tenancy.currentTenant;

    function switchTenant(tenantId: number) {
        if (tenantId === currentTenant?.id) {
            return;
        }

        router.post('/tenant/switch', {
            tenant_id: tenantId,
        });
    }

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className="lenya-app-sidebar"
        >
            <SidebarHeader className="lenya-app-sidebar-header">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>

                    {currentTenant && (
                        <SidebarMenuItem>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <SidebarMenuButton
                                        size="lg"
                                        tooltip={currentTenant.name}
                                    >
                                        <div className="lenya-sidebar-tenant-mark flex aspect-square size-8 items-center justify-center rounded-lg">
                                            <Building2 className="size-4" />
                                        </div>

                                        <div className="grid flex-1 text-left text-sm leading-tight">
                                            <span className="truncate font-semibold">
                                                {currentTenant.name}
                                            </span>
                                            <span className="truncate text-xs text-muted-foreground">
                                                {translate(locale, 'navigation.activeWorkspace')}
                                            </span>
                                        </div>

                                        <ChevronsUpDown className="ml-auto size-4" />
                                    </SidebarMenuButton>
                                </DropdownMenuTrigger>

                                <DropdownMenuContent
                                    className="w-64"
                                    align="start"
                                    side="bottom"
                                >
                                    <DropdownMenuLabel>
                                        {translate(locale, 'navigation.selectTenant')}
                                    </DropdownMenuLabel>

                                    <DropdownMenuSeparator />

                                    {tenancy.tenants.map((tenant) => (
                                        <DropdownMenuItem
                                            key={tenant.id}
                                            onSelect={() =>
                                                switchTenant(tenant.id)
                                            }
                                            className="flex items-center gap-2"
                                        >
                                            <Building2 className="size-4 text-muted-foreground" />

                                            <span className="flex-1 truncate">
                                                {tenant.name}
                                            </span>

                                            {tenant.id === currentTenant.id && (
                                                <Check className="size-4" />
                                            )}
                                        </DropdownMenuItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="lenya-app-sidebar-content">
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter className="lenya-app-sidebar-footer">
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
