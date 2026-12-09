import { Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    Check,
    ChevronsUpDown,
    FolderGit2,
    LayoutGrid,
    Menu,
} from 'lucide-react';

import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import WorkspaceSwitcher from '@/components/workspaces/core/WorkspaceSwitcher';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard } from '@/routes';
import type { BreadcrumbItem, Tenancy, User } from '@/types';

const navigation = [{ title: 'داشبورد', href: dashboard(), icon: LayoutGrid }];
const resources = [
    { title: 'مستندات', href: 'https://laravel.com/docs', icon: BookOpen },
    {
        title: 'مخزن پروژه',
        href: 'https://github.com/moeinmehrabanstarboy/lenya-ci-public',
        icon: FolderGit2,
    },
];

type Props = { breadcrumbs?: BreadcrumbItem[] };

export function AppTopNavigation({ breadcrumbs = [] }: Props) {
    const { tenancy, auth } = usePage<{
        tenancy: Tenancy;
        auth: { user: User | null };
    }>().props;
    const { isCurrentUrl } = useCurrentUrl();
    const currentTenant = tenancy.currentTenant;

    function switchTenant(tenantId: number) {
        if (tenantId !== currentTenant?.id) {
            router.post('/tenant/switch', { tenant_id: tenantId });
        }
    }

    return (
        <header className="sticky top-0 z-40 w-full border-b border-border/70 bg-background/90 shadow-sm shadow-black/[0.02] backdrop-blur-xl">
            <div className="mx-auto flex min-h-16 w-full max-w-[1600px] items-center gap-3 px-4 sm:px-6 lg:px-8">
                <div className="flex shrink-0 items-center gap-2">
                    <div className="lg:hidden">
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button variant="outline" size="icon" aria-label="باز کردن منوی ناوبری">
                                    <Menu className="size-5" />
                                </Button>
                            </SheetTrigger>
                            <SheetContent side="right" className="w-[min(88vw,360px)] gap-0 p-0">
                                <SheetHeader className="border-b px-5 py-5 text-right">
                                    <SheetTitle className="text-right">ناوبری لنیا</SheetTitle>
                                    <div className="pt-2">
                                        <AppLogo />
                                    </div>
                                </SheetHeader>
                                <nav aria-label="ناوبری اصلی" className="flex flex-col gap-2 p-4">
                                    {navigation.map((item) => {
                                        const Icon = item.icon;
                                        const active = isCurrentUrl(item.href);
                                        return (
                                            <SheetClose asChild key={item.title}>
                                                <Link
                                                    href={item.href}
                                                    prefetch
                                                    aria-current={active ? 'page' : undefined}
                                                    className={`flex min-h-12 items-center gap-3 rounded-xl px-4 text-sm font-semibold transition-colors ${active ? 'bg-primary text-primary-foreground shadow-sm' : 'text-foreground hover:bg-muted'}`}
                                                >
                                                    <Icon className="size-5" />
                                                    {item.title}
                                                </Link>
                                            </SheetClose>
                                        );
                                    })}
                                </nav>
                                <div className="mt-auto border-t p-4">
                                    <p className="mb-3 px-2 text-xs font-semibold text-muted-foreground">دسترسی سریع</p>
                                    {resources.map((item) => {
                                        const Icon = item.icon;
                                        return (
                                            <a key={item.title} href={item.href} target="_blank" rel="noreferrer" className="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">
                                                <Icon className="size-4" />
                                                {item.title}
                                            </a>
                                        );
                                    })}
                                </div>
                            </SheetContent>
                        </Sheet>
                    </div>
                    <Link href={dashboard()} prefetch aria-label="رفتن به داشبورد لنیا" className="flex min-w-0 items-center gap-2">
                        <AppLogo />
                    </Link>
                </div>

                <nav aria-label="ناوبری اصلی" className="hidden h-16 items-center gap-1 lg:flex">
                    {navigation.map((item) => {
                        const Icon = item.icon;
                        const active = isCurrentUrl(item.href);
                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={`relative inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold transition-all ${active ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                            >
                                <Icon className="size-4" />
                                {item.title}
                                {active && <span className="absolute inset-x-4 -bottom-3 h-0.5 rounded-full bg-primary" />}
                            </Link>
                        );
                    })}
                </nav>

                <div className="mr-auto flex min-w-0 items-center gap-2 sm:gap-3">
                    {currentTenant && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" className="size-10 max-w-10 justify-center gap-0 rounded-xl px-2 sm:h-10 sm:max-w-60 sm:justify-start sm:gap-2 sm:px-3">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Building2 className="size-4" />
                                    </span>
                                    <span className="hidden min-w-0 flex-1 truncate text-right text-xs font-semibold sm:block sm:text-sm">{currentTenant.name}</span>
                                    <ChevronsUpDown className="hidden size-3.5 shrink-0 text-muted-foreground sm:block" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-64">
                                <DropdownMenuLabel>انتخاب فضای حساب</DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                {tenancy.tenants.map((tenant) => (
                                    <DropdownMenuItem key={tenant.id} onSelect={() => switchTenant(tenant.id)} className="gap-2">
                                        <Building2 className="size-4 text-muted-foreground" />
                                        <span className="flex-1 truncate">{tenant.name}</span>
                                        {tenant.id === currentTenant.id && <Check className="size-4" />}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {auth.user && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="ghost" className="h-10 max-w-10 gap-0 overflow-hidden rounded-xl px-1 sm:max-w-44 sm:gap-2 sm:px-2 [&>div:last-child]:hidden sm:[&>div:last-child]:grid">
                                    <UserInfo user={auth.user} />
                                    <ChevronsUpDown className="hidden size-3.5 text-muted-foreground sm:block" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-60">
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            </div>

            <div className="border-t border-border/50 bg-muted/[0.18]">
                <div className="mx-auto flex min-h-12 w-full max-w-[1600px] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2 sm:px-6 lg:px-8">
                    <div className="min-w-0">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                    <div className="ml-auto min-w-0 max-w-full">
                        <WorkspaceSwitcher
                            currentWorkspaceId={tenancy.currentWorkspaceId}
                            workspaces={tenancy.workspaces ?? []}
                        />
                    </div>
                </div>
            </div>
        </header>
    );
}
