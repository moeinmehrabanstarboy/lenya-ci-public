import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck, Inbox } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

import { Button } from '@/components/ui/button';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

type AnnouncementItem = {
    id: number;
    title: string;
    body: string;
    created_at: string;
    category: 'product' | 'workspace' | 'billing' | 'security';
    read_at: string | null;
};

type Props = {
    announcements: { unreadCount: number; recent: AnnouncementItem[] };
};

export function NotificationCenter() {
    const { announcements, locale: localePreference } = usePage<
        Props & { locale?: string }
    >().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const unreadCount = announcements.unreadCount;
    const [markingAllRead, setMarkingAllRead] = useState(false);
    const [markAllReadStatus, setMarkAllReadStatus] = useState<
        'success' | 'error' | null
    >(null);
    const unreadCountLabel = numberFormatter.format(unreadCount);

    function markAllRead(): void {
        if (markingAllRead || unreadCount === 0) return;

        setMarkAllReadStatus(null);
        setMarkingAllRead(true);
        router.patch(
            '/announcements/read-all',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.announcement.bulk_mark_read',
                    );
                    setMarkAllReadStatus('success');
                },
                onError: () => setMarkAllReadStatus('error'),
                onFinish: () => setMarkingAllRead(false),
            },
        );
    }
    const unreadAriaLabel = translate(
        locale,
        unreadCount > 0
            ? 'notifications.aria.unread'
            : 'notifications.aria.default',
        { count: unreadCountLabel },
    );
    const unreadSummary = translate(
        locale,
        unreadCount > 0
            ? 'notifications.summary.unread'
            : 'notifications.summary.allRead',
        { count: unreadCountLabel },
    );

    useEffect(() => {
        let interval: number | null = null;

        const stopPolling = () => {
            if (interval !== null) {
                window.clearInterval(interval);
                interval = null;
            }
        };

        let pollingInFlight = false;

        const pollNotifications = () => {
            if (
                document.visibilityState !== 'visible' ||
                pollingInFlight
            ) {
                return;
            }

            pollingInFlight = true;

            try {
                router.reload({
                    only: ['announcements'],
                    onFinish: () => {
                        pollingInFlight = false;
                    },
                });
            } catch {
                pollingInFlight = false;
            }
        };

        const handleVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                pollNotifications();

                if (interval === null) {
                    interval = window.setInterval(pollNotifications, 30000);
                }

                return;
            }

            stopPolling();
        };

        if (document.visibilityState === 'visible') {
            interval = window.setInterval(pollNotifications, 30000);
        }

        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
            stopPolling();
        };
    }, []);

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="lenya-notification-trigger relative size-11 shrink-0 rounded-xl p-0"
                    aria-label={unreadAriaLabel}
                >
                    <Bell className="size-[1.15rem]" />
                    {unreadCount > 0 && (
                        <span
                            key={unreadCount}
                            className="lenya-notification-badge"
                            aria-hidden="true"
                        >
                            {unreadCount > 99
                                ? translate(
                                      locale,
                                      'notifications.counter.overflow',
                                  )
                                : unreadCountLabel}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={10}
                className="lenya-notification-menu w-[min(92vw,390px)] p-0"
            >
                <div
                    dir={direction}
                    lang={locale}
                    className="flex w-full flex-col"
                >
                    <div className="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <DropdownMenuLabel className="p-0 text-sm font-extrabold">
                                {translate(locale, 'notifications.title')}
                            </DropdownMenuLabel>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {unreadSummary}
                            </p>
                        </div>
                        {unreadCount > 0 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-8 gap-1.5 px-2 text-xs"
                                disabled={markingAllRead}
                                aria-busy={markingAllRead}
                                onClick={markAllRead}
                            >
                                <CheckCheck className="size-3.5" />{' '}
                                {translate(
                                    locale,
                                    'notifications.action.markAllRead',
                                )}
                            </Button>
                        )}
                    </div>
                    {markAllReadStatus ? (
                        <p
                            role={
                                markAllReadStatus === 'error'
                                    ? 'alert'
                                    : 'status'
                            }
                            aria-live="polite"
                            className={
                                'mx-4 mb-2 rounded-md border px-3 py-2 text-xs ' +
                                (markAllReadStatus === 'error'
                                    ? 'border-destructive/40 text-destructive'
                                    : 'text-muted-foreground')
                            }
                        >
                            {translate(
                                locale,
                                markAllReadStatus === 'error'
                                    ? 'notifications.markAllRead.error'
                                    : 'notifications.markAllRead.success',
                            )}
                        </p>
                    ) : null}
                    <DropdownMenuSeparator />
                    {announcements.recent.length > 0 ? (
                        <div className="max-h-[min(65vh,440px)] overflow-y-auto p-2">
                            {announcements.recent.map((item) => (
                                <DropdownMenuItem key={item.id} asChild>
                                    <Link
                                        href="/announcements"
                                        className={
                                            'lenya-notification-row' +
                                            (!item.read_at ? ' is-unread' : '')
                                        }
                                    >
                                        <span
                                            className="lenya-notification-state-dot"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <strong>{item.title}</strong>
                                            <small className="block text-[0.7rem] font-semibold text-primary">
                                                {translate(
                                                    locale,
                                                    'notifications.category.' +
                                                        item.category,
                                                )}
                                            </small>
                                            <span>{item.body}</span>
                                            <time dateTime={item.created_at}>
                                                {formatLocaleDateTime(
                                                    item.created_at,
                                                    locale,
                                                )}
                                            </time>
                                        </span>
                                    </Link>
                                </DropdownMenuItem>
                            ))}
                        </div>
                    ) : (
                        <div className="px-5 py-9 text-center">
                            <Inbox className="mx-auto size-8 text-muted-foreground/50" />
                            <p className="mt-2 text-sm font-bold">
                                {translate(locale, 'notifications.empty.title')}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {translate(
                                    locale,
                                    'notifications.empty.description',
                                )}
                            </p>
                        </div>
                    )}
                    <DropdownMenuSeparator />
                    <div className="p-2">
                        <DropdownMenuItem asChild>
                            <Link
                                href="/announcements"
                                className="justify-center font-bold text-primary"
                            >
                                {translate(
                                    locale,
                                    'notifications.action.viewAll',
                                )}
                            </Link>
                        </DropdownMenuItem>
                    </div>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
