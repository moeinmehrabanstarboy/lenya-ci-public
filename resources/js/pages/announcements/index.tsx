import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Bell,
    CheckCheck,
    CircleCheck,
    Inbox,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type Announcement = {
    id: number;
    title: string;
    body: string;
    created_at: string;
    read_at: string | null;
};

type Props = {
    inbox: {
        data: Announcement[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    unreadCount: number;
    setupRequired?: boolean;
};

export default function AnnouncementsIndex({
    inbox,
    unreadCount,
    setupRequired = false,
}: Props) {
    const localePreference = usePage<{ locale?: string }>().props.locale;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );

    const previousLabel = translate(
        locale,
        'announcements.page.pagination.previous',
    ).toLocaleLowerCase(locale);
    const nextLabel = translate(
        locale,
        'announcements.page.pagination.next',
    ).toLocaleLowerCase(locale);

    return (
        <>
            <Head title={translate(locale, 'announcements.page.title')} />
            <main
                className="mx-auto max-w-5xl space-y-6"
                dir={direction}
                lang={locale}
            >
                <section className="relative overflow-hidden rounded-[1.7rem] border bg-card p-6 shadow-sm sm:p-8">
                    <div className="absolute -top-16 -left-12 size-48 rounded-full bg-primary/10 blur-3xl" />
                    <div className="relative flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <span className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                <Bell className="size-7" />
                            </span>
                            <div>
                                <p className="text-xs font-bold tracking-wide text-primary">
                                    {translate(
                                        locale,
                                        'announcements.page.eyebrow',
                                    )}
                                </p>
                                <h1 className="mt-1 text-2xl font-black">
                                    {translate(
                                        locale,
                                        'announcements.page.heading',
                                    )}
                                </h1>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'announcements.page.description',
                                    )}
                                </p>
                            </div>
                        </div>
                        {!setupRequired && unreadCount > 0 && (
                            <Button
                                variant="outline"
                                className="gap-2"
                                onClick={() =>
                                    router.patch(
                                        '/announcements/read-all',
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CheckCheck className="size-4" />
                                {translate(
                                    locale,
                                    'announcements.page.action.markAllRead',
                                )}
                            </Button>
                        )}
                    </div>
                    <div className="relative mt-6 flex flex-wrap gap-2 text-xs">
                        <span className="rounded-full bg-primary/10 px-3 py-1.5 font-bold text-primary">
                            {translate(
                                locale,
                                'announcements.page.unreadCount',
                                {
                                    count: numberFormatter.format(unreadCount),
                                },
                            )}
                        </span>
                        <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-muted-foreground">
                            {translate(
                                locale,
                                'announcements.page.totalCount',
                                {
                                    count: numberFormatter.format(inbox.total),
                                },
                            )}
                        </span>
                    </div>
                </section>

                {setupRequired && (
                    <section
                        role="status"
                        className="flex items-start gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-5 text-sm"
                    >
                        <AlertTriangle className="mt-0.5 size-5 shrink-0 text-amber-600" />
                        <div className="min-w-0">
                            <h2 className="font-extrabold">
                                {translate(
                                    locale,
                                    'announcements.page.setup.title',
                                )}
                            </h2>
                            <p className="mt-1 leading-7 text-muted-foreground">
                                {translate(
                                    locale,
                                    'announcements.page.setup.description',
                                )}
                            </p>
                            <code
                                dir="ltr"
                                className="mt-3 inline-block rounded-lg border bg-muted px-3 py-2 font-mono text-xs"
                            >
                                php artisan migrate
                            </code>
                        </div>
                    </section>
                )}

                {!setupRequired && inbox.data.length > 0 ? (
                    <div className="space-y-3">
                        {inbox.data.map((item) => {
                            const unread = !item.read_at;

                            return (
                                <article
                                    key={item.id}
                                    className={
                                        'lenya-announcement-card' +
                                        (unread ? ' is-unread' : ' is-read')
                                    }
                                >
                                    <div className="flex items-start gap-3">
                                        <span className="lenya-announcement-card-icon">
                                            {unread ? (
                                                <Bell className="size-5" />
                                            ) : (
                                                <CircleCheck className="size-5" />
                                            )}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="font-extrabold">
                                                    {item.title}
                                                </h2>
                                                {unread ? (
                                                    <span className="rounded-full bg-primary/10 px-2 py-0.5 text-[0.65rem] font-extrabold text-primary">
                                                        {translate(
                                                            locale,
                                                            'announcements.page.status.new',
                                                        )}
                                                    </span>
                                                ) : (
                                                    <span className="text-[0.65rem] font-semibold text-muted-foreground">
                                                        {translate(
                                                            locale,
                                                            'announcements.page.status.read',
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-2 text-sm leading-7 whitespace-pre-wrap text-muted-foreground">
                                                {item.body}
                                            </p>
                                            <time
                                                className="mt-3 block text-xs text-muted-foreground"
                                                dateTime={item.created_at}
                                            >
                                                {formatLocaleDateTime(
                                                    item.created_at,
                                                    locale,
                                                )}
                                            </time>
                                        </div>
                                        {unread && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="shrink-0 gap-1.5"
                                                onClick={() =>
                                                    router.patch(
                                                        '/announcements/' +
                                                            item.id +
                                                            '/read',
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <CheckCheck className="size-4" />
                                                <span className="hidden sm:inline">
                                                    {translate(
                                                        locale,
                                                        'announcements.page.action.markRead',
                                                    )}
                                                </span>
                                            </Button>
                                        )}
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : !setupRequired ? (
                    <div className="rounded-3xl border border-dashed bg-card px-6 py-16 text-center">
                        <Inbox className="mx-auto size-10 text-muted-foreground/40" />
                        <h2 className="mt-4 font-extrabold">
                            {translate(
                                locale,
                                'announcements.page.empty.title',
                            )}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'announcements.page.empty.description',
                            )}
                        </p>
                    </div>
                ) : null}

                {!setupRequired && inbox.links.length > 3 && (
                    <nav
                        className="flex justify-center gap-2"
                        aria-label={translate(
                            locale,
                            'announcements.page.pagination.aria',
                        )}
                    >
                        {inbox.links
                            .filter((link) => {
                                const label = link.label
                                    .replace(/&laquo;|&raquo;/g, '')
                                    .replace(/<[^>]*>/g, '')
                                    .trim()
                                    .toLocaleLowerCase(locale);

                                return (
                                    label.includes(previousLabel) ||
                                    label.includes(nextLabel)
                                );
                            })
                            .map((link) => {
                                const label = link.label
                                    .replace(/&laquo;|&raquo;/g, '')
                                    .replace(/<[^>]*>/g, '')
                                    .trim()
                                    .toLocaleLowerCase(locale);
                                const isPrevious =
                                    label.includes(previousLabel);

                                return (
                                    <Button
                                        key={link.label}
                                        variant="outline"
                                        size="sm"
                                        aria-label={translate(
                                            locale,
                                            isPrevious
                                                ? 'announcements.page.pagination.previous'
                                                : 'announcements.page.pagination.next',
                                        )}
                                        disabled={!link.url}
                                        onClick={() =>
                                            link.url &&
                                            router.visit(link.url, {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        {translate(
                                            locale,
                                            isPrevious
                                                ? 'announcements.page.pagination.previous'
                                                : 'announcements.page.pagination.next',
                                        )}
                                    </Button>
                                );
                            })}
                    </nav>
                )}
            </main>
        </>
    );
}
