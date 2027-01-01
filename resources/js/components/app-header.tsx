import { Link, usePage } from '@inertiajs/react';
import { BookOpen, Folder, LayoutGrid, Menu } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import AppLogoIcon from '@/components/app-logo-icon';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    NavigationMenu,
    NavigationMenuItem,
    NavigationMenuList,
    navigationMenuTriggerStyle,
} from '@/components/ui/navigation-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn, toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { BreadcrumbItem, NavItem } from '@/types';
import { normalizeLocale, localeDirection, translate } from '@/lib/locale';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const mainNavItems: NavItem[] = [
    {
        title: 'header.dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const rightNavItems: NavItem[] = [
    {
        title: 'header.projectRepository',
        href: 'https://github.com/moeinmehrabanstarboy/lenya-ci-public',
        icon: Folder,
    },
    {
        title: 'header.documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

const activeItemStyles = 'lenya-legacy-app-header-link is-active';

export function AppHeader({ breadcrumbs = [] }: Props) {
    const page = usePage<{
        locale?: string;
        auth: { user?: import('@/types').User | null };
    }>();
    const { auth } = page.props;
    const locale = normalizeLocale(page.props.locale);
    const direction = localeDirection(locale);
    const getInitials = useInitials();
    const { isCurrentUrl, whenCurrentUrl } = useCurrentUrl();

    return (
        <header dir={direction} className="lenya-legacy-app-header">
            <a className="lenya-app-skip-link" href="#main-content">
                {translate(locale, 'header.skipToMain')}
            </a>
            <div className="lenya-legacy-app-header-main border-b">
                <div className="mx-auto flex h-16 items-center px-4 md:max-w-7xl">
                    {/* Mobile Menu */}
                    <div className="lg:hidden">
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={translate(
                                        locale,
                                        'header.openNavigation',
                                    )}
                                    className="ms-2 h-11 w-11 rounded-xl"
                                >
                                    <Menu className="h-5 w-5" />
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side={direction === 'rtl' ? 'right' : 'left'}
                                className="lenya-legacy-app-header-sheet flex h-full w-64 flex-col items-stretch justify-between bg-sidebar"
                            >
                                <SheetTitle className="sr-only">
                                    {translate(locale, 'header.openNavigation')}
                                </SheetTitle>
                                <SheetHeader className="flex justify-start text-start">
                                    <AppLogoIcon className="h-6 w-6 fill-current text-black dark:text-white" />
                                </SheetHeader>
                                <div className="flex h-full flex-1 flex-col space-y-4 p-4">
                                    <div className="flex h-full flex-col justify-between text-sm">
                                        <div className="flex flex-col space-y-4">
                                            {mainNavItems.map((item) => (
                                                <Link
                                                    key={translate(
                                                        locale,
                                                        item.title,
                                                    )}
                                                    href={item.href}
                                                    prefetch
                                                    aria-current={
                                                        isCurrentUrl(item.href)
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className="flex min-h-11 items-center gap-2 rounded-xl px-3 font-medium"
                                                >
                                                    {item.icon && (
                                                        <item.icon className="h-5 w-5" />
                                                    )}
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            item.title,
                                                        )}
                                                    </span>
                                                </Link>
                                            ))}
                                        </div>

                                        <div className="flex flex-col space-y-4">
                                            {rightNavItems.map((item) => (
                                                <a
                                                    key={translate(
                                                        locale,
                                                        item.title,
                                                    )}
                                                    href={toUrl(item.href)}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="flex min-h-11 items-center gap-2 rounded-xl px-3 font-medium"
                                                >
                                                    {item.icon && (
                                                        <item.icon className="h-5 w-5" />
                                                    )}
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            item.title,
                                                        )}
                                                    </span>
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            </SheetContent>
                        </Sheet>
                    </div>

                    <Link
                        href={dashboard()}
                        prefetch
                        aria-label={translate(locale, 'header.goDashboard')}
                        className="flex items-center space-x-2"
                    >
                        <AppLogo />
                    </Link>

                    {/* Desktop Navigation */}
                    <div className="ms-6 hidden h-full items-center space-x-6 lg:flex">
                        <NavigationMenu
                            aria-label={translate(
                                locale,
                                'header.desktopNavigation',
                            )}
                            className="flex h-full items-stretch"
                        >
                            <NavigationMenuList className="flex h-full items-stretch space-x-2">
                                {mainNavItems.map((item) => (
                                    <NavigationMenuItem
                                        key={translate(locale, item.title)}
                                        className="relative flex h-full items-center"
                                    >
                                        <Link
                                            href={item.href}
                                            prefetch
                                            aria-current={
                                                isCurrentUrl(item.href)
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={cn(
                                                navigationMenuTriggerStyle(),
                                                whenCurrentUrl(
                                                    item.href,
                                                    activeItemStyles,
                                                ),
                                                'lenya-legacy-app-header-link h-11 min-h-11 cursor-pointer rounded-xl px-3',
                                            )}
                                        >
                                            {item.icon && (
                                                <item.icon className="me-2 h-4 w-4" />
                                            )}
                                            {translate(locale, item.title)}
                                        </Link>
                                        {isCurrentUrl(item.href) && (
                                            <div className="lenya-legacy-nav-active-indicator absolute bottom-0 left-0 h-0.5 w-full translate-y-px"></div>
                                        )}
                                    </NavigationMenuItem>
                                ))}
                            </NavigationMenuList>
                        </NavigationMenu>
                    </div>

                    <div className="ms-auto flex items-center space-x-2">
                        <div className="ms-1 hidden items-center gap-1 lg:flex">
                            {rightNavItems.map((item) => (
                                <Tooltip key={item.title}>
                                    <TooltipTrigger>
                                        <a
                                            href={toUrl(item.href)}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="group inline-flex h-11 w-11 items-center justify-center rounded-xl bg-transparent p-0 text-sm font-medium text-accent-foreground ring-offset-background transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                                        >
                                            <span className="sr-only">
                                                {translate(locale, item.title)}
                                            </span>
                                            {item.icon && (
                                                <item.icon className="size-5 opacity-80 group-hover:opacity-100" />
                                            )}
                                        </a>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{translate(locale, item.title)}</p>
                                    </TooltipContent>
                                </Tooltip>
                            ))}
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    aria-label={translate(
                                        locale,
                                        'header.accountMenu',
                                    )}
                                    className="size-11 rounded-full p-1"
                                >
                                    <Avatar className="size-8 overflow-hidden rounded-full">
                                        <AvatarImage
                                            src={auth.user?.avatar}
                                            alt={auth.user?.name}
                                        />
                                        <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                                            {getInitials(auth.user?.name ?? '')}
                                        </AvatarFallback>
                                    </Avatar>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-56" align="end">
                                {auth.user && (
                                    <UserMenuContent user={auth.user} />
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </div>
            {breadcrumbs.length > 1 && (
                <div className="lenya-legacy-app-header-breadcrumbs flex w-full border-b">
                    <div className="mx-auto flex min-h-12 w-full items-center justify-start px-4 text-neutral-500 md:max-w-7xl">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}
        </header>
    );
}
