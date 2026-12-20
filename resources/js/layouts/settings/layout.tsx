import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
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

const sidebarNavItems: NavItem[] = [
    {
        title: 'پروفایل',
        href: edit(),
        icon: null,
    },
    {
        title: 'انتخاب آواتار',
        href: '/settings/avatar',
        icon: Sparkles,
    },
    {
        title: 'امنیت',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'حریم خصوصی و داده‌ها',
        href: '/settings/privacy',
        icon: null,
    },
    {
        title: 'بازخورد محصول',
        href: '/settings/feedback',
        icon: null,
    },
    {
        title: 'ظاهر',
        href: editAppearance(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div lang="fa" dir="rtl" className="lenya-settings-shell px-4 py-6">
            <div className="lenya-settings-heading">
                <Heading
                    title="تنظیمات حساب"
                    description="مدیریت اطلاعات شخصی، امنیت و ظاهر حساب"
                />
            </div>

            <div className="lenya-settings-layout flex flex-col lg:flex-row lg:gap-12">
                <aside className="lenya-settings-sidebar w-full max-w-xl lg:w-48">
                    <nav
                        className="lenya-settings-nav flex flex-col space-y-1 space-x-0"
                        aria-label="بخش‌های تنظیمات حساب"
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
                                            <item.icon className="h-4 w-4" />
                                        )}
                                        {item.title}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="lenya-settings-content min-w-0 flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
