import { Head, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useEffect, useState, type FormEvent } from 'react';
import {
    AlertTriangle,
    Archive,
    Bell,
    CheckCheck,
    CircleCheck,
    Inbox,
    RotateCcw,
    Search,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import BulkActionConfirmDialog from '@/components/workspaces/core/BulkActionConfirmDialog';
import BulkActionToolbar from '@/components/workspaces/core/BulkActionToolbar';
import { useBulkSelection } from '@/hooks/use-bulk-selection';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type AnnouncementView = 'all' | 'unread' | 'archived';
type AnnouncementCategory = 'product' | 'workspace' | 'billing' | 'security';
type AnnouncementCategoryFilter = 'all' | AnnouncementCategory;

type Announcement = {
    id: number;
    title: string;
    body: string;
    created_at: string;
    category: AnnouncementCategory;
    read_at: string | null;
    archived_at: string | null;
};

type Props = {
    filters: {
        q: string;
        view: AnnouncementView;
        category: AnnouncementCategoryFilter;
    };
    inbox: {
        data: Announcement[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    unreadCount: number;
    setupRequired?: boolean;
    bulkResult?: {
        action?: 'read' | 'archive';
        requested: number;
        updated: number;
        unchanged: number;
        failed: number;
        items: {
            announcementId: number;
            title: string;
            outcome: 'updated' | 'unchanged' | 'failed';
            message: string;
        }[];
    } | null;
};

export default function AnnouncementsIndex({
    inbox,
    filters,
    unreadCount,
    setupRequired = false,
    bulkResult,
}: Props) {
    const localePreference = usePage<Props & { locale?: string }>().props
        .locale;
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

    const [bulkPreview, setBulkPreview] = useState<number[] | null>(null);
    const [bulkArchivePreview, setBulkArchivePreview] = useState<
        number[] | null
    >(null);
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const [bulkArchiveProcessing, setBulkArchiveProcessing] = useState(false);
    const [markingAllRead, setMarkingAllRead] = useState(false);
    const [markingAnnouncementId, setMarkingAnnouncementId] = useState<
        number | null
    >(null);
    const [searchQuery, setSearchQuery] = useState(filters.q);
    const [isFilterLoading, setIsFilterLoading] = useState(false);
    const [categoryFilter, setCategoryFilter] =
        useState<AnnouncementCategoryFilter>(filters.category);
    const [archiveProcessingId, setArchiveProcessingId] = useState<
        number | null
    >(null);
    const [readActionStatus, setReadActionStatus] = useState<
        | 'single-success'
        | 'single-error'
        | 'all-success'
        | 'all-error'
        | 'archive-success'
        | 'archive-error'
        | 'restore-success'
        | 'restore-error'
        | null
    >(null);
    useEffect(() => {
        setSearchQuery(filters.q);
        setCategoryFilter(filters.category);
    }, [filters.q, filters.category]);
    const bulkSelectableAnnouncementIds = inbox.data
        .filter(
            (item) =>
                item.read_at === null &&
                item.archived_at === null &&
                item.category !== 'security',
        )
        .map((item) => item.id);
    const {
        selectedIds,
        validSelectedIds,
        selectedCount,
        maxSelection,
        selectionLimitReached,
        allSelected,
        toggle,
        toggleAll,
        clear,
    } = useBulkSelection(
        setupRequired || filters.view === 'archived'
            ? []
            : bulkSelectableAnnouncementIds,
        'announcements-inbox',
    );

    function visitFilters(
        view: AnnouncementView = filters.view,
        category: AnnouncementCategoryFilter = categoryFilter,
    ): void {
        const query = searchQuery.trim();
        const data: {
            q?: string;
            view: AnnouncementView;
            category: AnnouncementCategoryFilter;
        } = { view, category };
        if (query !== '') data.q = query;

        clear();
        setBulkPreview(null);
        setBulkArchivePreview(null);
        setReadActionStatus(null);
        setIsFilterLoading(true);
        router.get('/announcements', data, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onFinish: () => setIsFilterLoading(false),
        });
    }

    function submitSearch(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        visitFilters(filters.view);
    }

    function updateView(view: AnnouncementView): void {
        visitFilters(view);
    }

    function updateCategory(category: AnnouncementCategoryFilter): void {
        setCategoryFilter(category);
        visitFilters(filters.view, category);
    }

    function updateAnnouncementArchive(
        item: Announcement,
        archived: boolean,
    ): void {
        if (
            archiveProcessingId !== null ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            bulkProcessing ||
            bulkArchiveProcessing
        ) {
            return;
        }

        setReadActionStatus(null);
        setArchiveProcessingId(item.id);
        router.patch(
            '/announcements/' + item.id + (archived ? '/archive' : '/restore'),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    clear();
                    setReadActionStatus(
                        archived ? 'archive-success' : 'restore-success',
                    );
                },
                onError: () =>
                    setReadActionStatus(
                        archived ? 'archive-error' : 'restore-error',
                    ),
                onFinish: () => setArchiveProcessingId(null),
            },
        );
    }

    function markAllRead(): void {
        if (
            unreadCount === 0 ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null ||
            bulkProcessing ||
            bulkArchiveProcessing
        ) {
            return;
        }

        setReadActionStatus(null);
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
                    setReadActionStatus('all-success');
                },
                onError: () => setReadActionStatus('all-error'),
                onFinish: () => setMarkingAllRead(false),
            },
        );
    }

    function markAnnouncementRead(item: Announcement): void {
        if (
            item.read_at !== null ||
            item.archived_at !== null ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null ||
            bulkProcessing ||
            bulkArchiveProcessing
        ) {
            return;
        }

        setReadActionStatus(null);
        setMarkingAnnouncementId(item.id);
        router.patch(
            '/announcements/' + item.id + '/read',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.announcement.mark_read',
                    );
                    setReadActionStatus('single-success');
                },
                onError: () => setReadActionStatus('single-error'),
                onFinish: () => setMarkingAnnouncementId(null),
            },
        );
    }

    function prepareBulkMarkRead() {
        if (
            validSelectedIds.length === 0 ||
            bulkProcessing ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null ||
            bulkArchiveProcessing
        ) {
            return;
        }
        setBulkPreview(validSelectedIds);
    }

    function confirmBulkMarkRead() {
        if (
            !bulkPreview ||
            bulkProcessing ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null ||
            bulkArchiveProcessing
        ) {
            return;
        }

        const announcementIds = bulkPreview;
        setBulkPreview(null);
        setBulkProcessing(true);

        router.patch(
            '/announcements/read-selected',
            { announcement_ids: announcementIds },
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.announcement.bulk_mark_read',
                    );
                    clear();
                },
                onFinish: () => setBulkProcessing(false),
            },
        );
    }

    function prepareBulkArchive(): void {
        if (
            validSelectedIds.length === 0 ||
            bulkProcessing ||
            bulkArchiveProcessing ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null
        ) {
            return;
        }

        setBulkArchivePreview(validSelectedIds);
    }

    function confirmBulkArchive(): void {
        if (
            !bulkArchivePreview ||
            bulkProcessing ||
            bulkArchiveProcessing ||
            markingAllRead ||
            markingAnnouncementId !== null ||
            archiveProcessingId !== null
        ) {
            return;
        }

        const announcementIds = bulkArchivePreview;
        setBulkArchivePreview(null);
        setBulkArchiveProcessing(true);

        router.patch(
            '/announcements/archive-selected',
            { announcement_ids: announcementIds },
            {
                preserveScroll: true,
                onSuccess: () => clear(),
                onFinish: () => setBulkArchiveProcessing(false),
            },
        );
    }

    return (
        <>
            <Head title={translate(locale, 'announcements.page.title')} />
            <main
                className="mx-auto max-w-5xl space-y-6"
                dir={direction}
                lang={locale}
            >
                <PageContextHeader
                    title={
                        <>{translate(locale, 'announcements.page.heading')}</>
                    }
                    description={
                        <>
                            {translate(
                                locale,
                                'announcements.page.description',
                            )}
                        </>
                    }
                    eyebrow={
                        <>{translate(locale, 'announcements.page.eyebrow')}</>
                    }
                    dataTourTarget="announcements-overview"
                >
                    <section className="relative overflow-hidden rounded-[1.7rem] border bg-card p-6 shadow-sm sm:p-8">
                        {
                            <>
                                <div className="absolute -top-16 -left-12 size-48 rounded-full bg-primary/10 blur-3xl" />
                                <div className="relative flex flex-wrap items-center justify-between gap-4">
                                    <div className="flex items-center gap-4">
                                        <span className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                            <Bell className="size-7" />
                                        </span>
                                    </div>
                                    {!setupRequired && unreadCount > 0 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="gap-2"
                                            disabled={
                                                markingAllRead ||
                                                markingAnnouncementId !==
                                                    null ||
                                                bulkProcessing ||
                                                bulkArchiveProcessing
                                            }
                                            aria-busy={markingAllRead}
                                            onClick={markAllRead}
                                        >
                                            <CheckCheck className="size-4" />
                                            {translate(
                                                locale,
                                                'announcements.page.action.markAllRead',
                                            )}
                                        </Button>
                                    )}
                                </div>
                                {readActionStatus ? (
                                    <p
                                        role={
                                            readActionStatus.endsWith('error')
                                                ? 'alert'
                                                : 'status'
                                        }
                                        aria-live="polite"
                                        className="rounded-xl border px-4 py-3 text-sm"
                                    >
                                        {translate(
                                            locale,
                                            readActionStatus ===
                                                'single-success'
                                                ? 'notifications.markRead.success'
                                                : readActionStatus ===
                                                    'single-error'
                                                  ? 'notifications.markRead.error'
                                                  : readActionStatus ===
                                                      'all-success'
                                                    ? 'notifications.markAllRead.success'
                                                    : readActionStatus ===
                                                        'all-error'
                                                      ? 'notifications.markAllRead.error'
                                                      : readActionStatus ===
                                                          'archive-success'
                                                        ? 'announcements.page.archive.success'
                                                        : readActionStatus ===
                                                            'archive-error'
                                                          ? 'announcements.page.archive.error'
                                                          : readActionStatus ===
                                                              'restore-success'
                                                            ? 'announcements.page.restore.success'
                                                            : 'announcements.page.restore.error',
                                        )}
                                    </p>
                                ) : null}
                                <div className="relative mt-6 flex flex-wrap gap-2 text-xs">
                                    <span className="rounded-full bg-primary/10 px-3 py-1.5 font-bold text-primary">
                                        {translate(
                                            locale,
                                            'announcements.page.unreadCount',
                                            {
                                                count: numberFormatter.format(
                                                    unreadCount,
                                                ),
                                            },
                                        )}
                                    </span>
                                    <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-muted-foreground">
                                        {translate(
                                            locale,
                                            'announcements.page.totalCount',
                                            {
                                                count: numberFormatter.format(
                                                    inbox.total,
                                                ),
                                            },
                                        )}
                                    </span>
                                </div>
                            </>
                        }
                    </section>
                </PageContextHeader>

                <div
                    data-lenya-tour-target="announcements-inbox"
                    className="space-y-6"
                    aria-busy={isFilterLoading}
                >
                    {!setupRequired && (
                        <section className="rounded-2xl border bg-card p-4 shadow-sm">
                            <form
                                role="search"
                                aria-label={translate(
                                    locale,
                                    'announcements.page.search.label',
                                )}
                                onSubmit={submitSearch}
                                className="flex flex-col gap-3 sm:flex-row"
                            >
                                <div className="relative min-w-0 flex-1">
                                    <Search
                                        aria-hidden="true"
                                        className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <label
                                        htmlFor="announcement-search"
                                        className="sr-only"
                                    >
                                        {translate(
                                            locale,
                                            'announcements.page.search.label',
                                        )}
                                    </label>
                                    <Input
                                        id="announcement-search"
                                        value={searchQuery}
                                        onChange={(event) =>
                                            setSearchQuery(event.target.value)
                                        }
                                        maxLength={120}
                                        placeholder={translate(
                                            locale,
                                            'announcements.page.search.placeholder',
                                        )}
                                        className="h-11 ps-10"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    className="gap-2"
                                    disabled={isFilterLoading}
                                >
                                    <Search
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'announcements.page.search.submit',
                                    )}
                                </Button>
                            </form>
                            <div
                                className="mt-3 flex flex-wrap gap-2"
                                role="group"
                                aria-label={translate(
                                    locale,
                                    'announcements.page.view.aria',
                                )}
                            >
                                {(['all', 'unread', 'archived'] as const).map(
                                    (view) => (
                                        <Button
                                            key={view}
                                            type="button"
                                            size="sm"
                                            variant={
                                                filters.view === view
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-pressed={filters.view === view}
                                            disabled={isFilterLoading}
                                            onClick={() => updateView(view)}

                                            className="min-h-11"
                                        >
                                            {translate(
                                                locale,
                                                'announcements.page.view.' +
                                                    view,
                                            )}
                                        </Button>
                                    ),
                                )}
                            </div>
                            <div className="mt-4 flex flex-col gap-1.5 sm:max-w-xs">
                                <label
                                    htmlFor="announcement-category-filter"
                                    className="text-sm font-semibold"
                                >
                                    {translate(
                                        locale,
                                        'announcements.page.category.label',
                                    )}
                                </label>
                                <select
                                    id="announcement-category-filter"
                                    value={categoryFilter}
                                    disabled={isFilterLoading}
                                    onChange={(event) =>
                                        updateCategory(
                                            event.target
                                                .value as AnnouncementCategoryFilter,
                                        )
                                    }
                                    className="h-11 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="all">
                                        {translate(
                                            locale,
                                            'announcements.page.category.all',
                                        )}
                                    </option>
                                    {(
                                        [
                                            'product',
                                            'workspace',
                                            'billing',
                                            'security',
                                        ] as const
                                    ).map((category) => (
                                        <option key={category} value={category}>
                                            {translate(
                                                locale,
                                                'notifications.category.' +
                                                    category,
                                            )}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </section>
                    )}

                    {!setupRequired &&
                    bulkSelectableAnnouncementIds.length > 0 ? (
                        <BulkActionToolbar
                            selectedCount={selectedCount}
                            totalCount={bulkSelectableAnnouncementIds.length}
                            allSelected={allSelected}
                            onToggleAll={toggleAll}
                            onClear={clear}
                            limitReached={
                                selectionLimitReached &&
                                bulkSelectableAnnouncementIds.length >
                                    selectedCount
                            }
                            limitReachedLabel={translate(
                                locale,
                                'bulkAction.selection.limitReached',
                                { count: numberFormatter.format(maxSelection) },
                            )}
                            selectionLabel={translate(
                                locale,
                                'announcements.page.bulk.selected',
                                {
                                    count: numberFormatter.format(
                                        selectedCount,
                                    ),
                                },
                            )}
                            totalLabel={translate(
                                locale,
                                'announcements.page.bulk.available',
                                {
                                    count: numberFormatter.format(
                                        bulkSelectableAnnouncementIds.length,
                                    ),
                                },
                            )}
                            clearLabel={translate(
                                locale,
                                'announcements.page.bulk.clear',
                            )}
                            ariaLabel={translate(
                                locale,
                                'announcements.page.bulk.toolbar',
                            )}
                            selectAllAriaLabel={translate(
                                locale,
                                'announcements.page.bulk.selectAll',
                            )}
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    selectedCount === 0 ||
                                    bulkProcessing ||
                                    bulkArchiveProcessing
                                }
                                onClick={prepareBulkMarkRead}

                                className="min-h-11"
                            >
                                <CheckCheck
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {translate(
                                    locale,
                                    'announcements.page.bulk.markSelectedRead',
                                )}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    selectedCount === 0 ||
                                    bulkProcessing ||
                                    bulkArchiveProcessing
                                }
                                onClick={prepareBulkArchive}

                                className="min-h-11"
                            >
                                <Archive
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {translate(
                                    locale,
                                    'announcements.page.bulk.archiveSelected',
                                )}
                            </Button>
                        </BulkActionToolbar>
                    ) : null}

                    {bulkResult ? (
                        <section
                            role={bulkResult.failed > 0 ? 'alert' : 'status'}
                            className="announcement-bulk-result rounded-2xl border bg-card p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-bold">
                                    {translate(
                                        locale,
                                        'announcements.page.bulk.resultTitle',
                                    )}
                                </h2>
                                <span className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'announcements.page.bulk.requested',
                                        {
                                            count: numberFormatter.format(
                                                bulkResult.requested,
                                            ),
                                        },
                                    )}
                                </span>
                            </div>
                            <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                <span>
                                    {translate(
                                        locale,
                                        bulkResult.action === 'archive'
                                            ? 'announcements.page.bulk.archived'
                                            : 'announcements.page.bulk.updated',
                                        {
                                            count: numberFormatter.format(
                                                bulkResult.updated,
                                            ),
                                        },
                                    )}
                                </span>
                                <span>
                                    {translate(
                                        locale,
                                        'announcements.page.bulk.unchanged',
                                        {
                                            count: numberFormatter.format(
                                                bulkResult.unchanged,
                                            ),
                                        },
                                    )}
                                </span>
                                <span>
                                    {translate(
                                        locale,
                                        'announcements.page.bulk.failed',
                                        {
                                            count: numberFormatter.format(
                                                bulkResult.failed,
                                            ),
                                        },
                                    )}
                                </span>
                            </div>
                            <ul className="mt-3 grid gap-2 text-sm">
                                {bulkResult.items.map((item) => (
                                    <li
                                        key={item.announcementId}
                                        className="flex flex-wrap justify-between gap-2 border-t border-border/70 pt-2"
                                    >
                                        <span className="font-medium">
                                            {item.title}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {item.message}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ) : null}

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
                        <div className="space-y-3" aria-busy={isFilterLoading}>
                            {inbox.data.map((item) => {
                                const unread = !item.read_at;
                                const archived = item.archived_at !== null;

                                return (
                                    <article
                                        key={item.id}
                                        className={
                                            'lenya-announcement-card flex min-h-[16rem] items-stretch gap-3 rounded-2xl border bg-card p-4 shadow-sm transition-colors duration-200 sm:min-h-[15rem] sm:gap-4' +
                                            (unread
                                                ? ' is-unread'
                                                : ' is-read') +
                                            (archived ? ' is-archived' : '')
                                        }
                                    >
                                        <div className="flex shrink-0 pt-1">
                                            <Checkbox
                                                checked={selectedIds.includes(
                                                    item.id,
                                                )}
                                                disabled={
                                                    !unread ||
                                                    archived ||
                                                    item.category ===
                                                        'security' ||
                                                    archiveProcessingId !==
                                                        null ||
                                                    (selectionLimitReached &&
                                                        !selectedIds.includes(
                                                            item.id,
                                                        )) ||
                                                    bulkProcessing ||
                                                    bulkArchiveProcessing
                                                }
                                                onCheckedChange={(checked) =>
                                                    toggle(
                                                        item.id,
                                                        checked === true,
                                                    )
                                                }
                                                aria-label={translate(
                                                    locale,
                                                    'announcements.page.bulk.selectItem',
                                                    { title: item.title },
                                                )}
                                            />
                                        </div>
                                        <span className="mt-1 flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            {unread ? (
                                                <Bell className="size-5" />
                                            ) : (
                                                <CircleCheck className="size-5" />
                                            )}
                                        </span>
                                        <div className="flex min-w-0 flex-1 flex-col">
                                            <div className="min-h-[6.25rem]">
                                                <h2 className="min-h-[3rem] leading-6 font-extrabold break-words">
                                                    {item.title}
                                                </h2>
                                                <div className="mt-1 flex min-h-[3rem] flex-wrap items-center gap-2">
                                                    <span className="rounded-full bg-muted px-2.5 py-1 text-[0.65rem] font-semibold whitespace-nowrap text-muted-foreground">
                                                        {translate(
                                                            locale,
                                                            'notifications.category.' +
                                                                item.category,
                                                        )}
                                                    </span>
                                                    {unread ? (
                                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-[0.65rem] font-extrabold whitespace-nowrap text-primary">
                                                            {translate(
                                                                locale,
                                                                'announcements.page.status.new',
                                                            )}
                                                        </span>
                                                    ) : (
                                                        <span className="text-[0.65rem] font-semibold whitespace-nowrap text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'announcements.page.status.read',
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <p className="mt-2 min-h-[5.25rem] text-sm leading-7 break-words whitespace-pre-wrap text-muted-foreground">
                                                {item.body}
                                            </p>
                                            <time
                                                className="mt-3 block min-h-5 text-xs leading-5 text-muted-foreground"
                                                dateTime={item.created_at}
                                            >
                                                {formatLocaleDateTime(
                                                    item.created_at,
                                                    locale,
                                                )}
                                            </time>
                                        </div>
                                        <div className="flex w-11 shrink-0 flex-col gap-1 sm:w-32">
                                            {unread && !archived ? (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-11 w-full justify-center gap-1.5 px-2 sm:justify-start"
                                                    disabled={
                                                        markingAllRead ||
                                                        markingAnnouncementId !==
                                                            null ||
                                                        archiveProcessingId !==
                                                            null ||
                                                        bulkProcessing ||
                                                        bulkArchiveProcessing
                                                    }
                                                    aria-busy={
                                                        markingAnnouncementId ===
                                                        item.id
                                                    }
                                                    onClick={() =>
                                                        markAnnouncementRead(
                                                            item,
                                                        )
                                                    }
                                                >
                                                    <CheckCheck className="size-4 shrink-0" />
                                                    <span className="hidden whitespace-nowrap sm:inline">
                                                        {translate(
                                                            locale,
                                                            'announcements.page.action.markRead',
                                                        )}
                                                    </span>
                                                </Button>
                                            ) : (
                                                <span
                                                    aria-hidden="true"
                                                    className="h-11 w-full shrink-0"
                                                />
                                            )}
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="h-11 w-full justify-center gap-1.5 px-2 sm:justify-start"
                                                disabled={
                                                    markingAllRead ||
                                                    markingAnnouncementId !==
                                                        null ||
                                                    archiveProcessingId !==
                                                        null ||
                                                    bulkProcessing ||
                                                    bulkArchiveProcessing
                                                }
                                                aria-label={translate(
                                                    locale,
                                                    archived
                                                        ? 'announcements.page.action.restore'
                                                        : 'announcements.page.action.archive',
                                                )}
                                                aria-busy={
                                                    archiveProcessingId ===
                                                    item.id
                                                }
                                                onClick={() =>
                                                    updateAnnouncementArchive(
                                                        item,
                                                        !archived,
                                                    )
                                                }
                                            >
                                                {archived ? (
                                                    <RotateCcw
                                                        className="size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <Archive
                                                        className="size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                                <span className="hidden whitespace-nowrap sm:inline">
                                                    {translate(
                                                        locale,
                                                        archived
                                                            ? 'announcements.page.action.restore'
                                                            : 'announcements.page.action.archive',
                                                    )}
                                                </span>
                                            </Button>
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
                                    filters.q !== ''
                                        ? 'announcements.page.empty.search.title'
                                        : filters.view === 'archived'
                                          ? 'announcements.page.empty.archive.title'
                                          : 'announcements.page.empty.title',
                                )}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    filters.q !== ''
                                        ? 'announcements.page.empty.search.description'
                                        : filters.view === 'archived'
                                          ? 'announcements.page.empty.archive.description'
                                          : 'announcements.page.empty.description',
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

                                            className="min-h-11"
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
                </div>
            </main>

            {!setupRequired ? (
                <>
                    <BulkActionConfirmDialog
                        open={bulkPreview !== null}
                        onOpenChange={(open) => {
                            if (!open) setBulkPreview(null);
                        }}
                        title={translate(
                            locale,
                            'announcements.page.bulk.confirmTitle',
                        )}
                        description={translate(
                            locale,
                            'announcements.page.bulk.confirmDescription',
                        )}
                        confirmLabel={translate(
                            locale,
                            'announcements.page.bulk.confirmAction',
                        )}
                        cancelLabel={translate(
                            locale,
                            'announcements.page.bulk.cancel',
                        )}
                        items={
                            bulkPreview
                                ? inbox.data
                                      .filter((item) =>
                                          bulkPreview.includes(item.id),
                                      )
                                      .map((item) => ({
                                          id: item.id,
                                          label: item.title,
                                          description: formatLocaleDateTime(
                                              item.created_at,
                                              locale,
                                          ),
                                      }))
                                : []
                        }
                        warning={translate(
                            locale,
                            'announcements.page.bulk.warning',
                        )}
                        direction={direction}
                        numberLocale={locale === 'fa' ? 'fa-IR' : locale}
                        pending={bulkProcessing || bulkArchiveProcessing}
                        onConfirm={confirmBulkMarkRead}
                    />
                    <BulkActionConfirmDialog
                        open={bulkArchivePreview !== null}
                        onOpenChange={(open) => {
                            if (!open) setBulkArchivePreview(null);
                        }}
                        title={translate(
                            locale,
                            'announcements.page.bulk.archiveConfirmTitle',
                        )}
                        description={translate(
                            locale,
                            'announcements.page.bulk.archiveConfirmDescription',
                        )}
                        confirmLabel={translate(
                            locale,
                            'announcements.page.bulk.archiveConfirmAction',
                        )}
                        cancelLabel={translate(
                            locale,
                            'announcements.page.bulk.cancel',
                        )}
                        items={
                            bulkArchivePreview
                                ? inbox.data
                                      .filter((item) =>
                                          bulkArchivePreview.includes(item.id),
                                      )
                                      .map((item) => ({
                                          id: item.id,
                                          label: item.title,
                                          description: formatLocaleDateTime(
                                              item.created_at,
                                              locale,
                                          ),
                                      }))
                                : []
                        }
                        warning={translate(
                            locale,
                            'announcements.page.bulk.archiveWarning',
                        )}
                        direction={direction}
                        numberLocale={locale === 'fa' ? 'fa-IR' : locale}
                        pending={bulkArchiveProcessing}
                        onConfirm={confirmBulkArchive}
                    />
                </>
            ) : null}
        </>
    );
}
