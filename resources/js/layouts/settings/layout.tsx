import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    Database,
    MessageSquareText,
    Palette,
    ShieldCheck,
    Sparkles,
    UserRound,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

const sidebarNavItems: NavItem[] = [
    {
        title: 'settings.nav.profile',
        href: edit(),
        icon: UserRound,
    },
    {
        title: 'settings.nav.avatar',
        href: '/settings/avatar',
        icon: Sparkles,
    },
    {
        title: 'settings.nav.security',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'settings.nav.privacy',
        href: '/settings/privacy',
        icon: Database,
    },
    { title: 'settings.nav.notifications', href: '/settings/notifications', icon: Bell },
    {
        title: 'settings.nav.feedback',
        href: '/settings/feedback',
        icon: MessageSquareText,
    },
    {
        title: 'settings.nav.appearance',
        href: editAppearance(),
        icon: Palette,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { locale: localePreference } = usePage<{ locale?: string }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);

    return (
        <div lang={locale} dir={direction} className="lenya-settings-shell px-4 py-6">
            <div className="lenya-settings-heading">
                <Heading
                    title={translate(locale, 'settings.layout.title')}
                    description={translate(locale, 'settings.layout.description')}
                />
            </div>

            <div className="lenya-settings-layout flex flex-col lg:flex-row lg:gap-12">
                <aside className="lenya-settings-sidebar w-full max-w-xl lg:w-48">
                    <nav
                        className="lenya-settings-nav flex flex-col space-y-1 space-x-0"
                        aria-label={translate(locale, 'settings.layout.navAria')}
                    >
                        {sidebarNavItems.map((item, index) => {
                            const active = isCurrentOrParentUrl(item.href);

                            return (
                                <Button
                                    key={`${toUrl(item.href)}-${index}`}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn(
                                        'lenya-settings-link w-full justify-start',
                                        active && 'is-active',
                                    )}
                                >
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                    >
                                        {item.icon && (
                                            <item.icon className={cn('h-4 w-4', active ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                                        )}
                                        {translate(locale, item.title)}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="lenya-settings-content min-w-0 flex-1 md:max-w-2xl">
                    <section className="mx-auto w-full max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
