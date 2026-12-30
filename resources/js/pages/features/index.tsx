import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    Clock3,
    Check,
    Compass,
    Copy,
    Grid3X3,
    LoaderCircle,
    Pin,
    PinOff,
    Search,
    Sparkles,
    Zap,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    type MouseEvent,
} from 'react';
import { toast } from 'sonner';

import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    buildShortcutGroups,
    type ShortcutGroup,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import { useClipboard } from '@/hooks/use-clipboard';
import { normalizeSearchText } from '@/lib/search-normalization';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    DEFAULT_NAVIGATION_PREFERENCES,
    recordNavigationShortcutUse,
    setNavigationShortcutPinned,
    type NavigationShortcutPreferences,
} from '@/lib/navigation-preferences';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import type { Tenancy, WorkspaceSummary } from '@/types';

type PageProps = {
    locale?: string;
    tenancy?: Tenancy | null;
    uxPreferences?: {
        navigation?: NavigationShortcutPreferences;
    };
};

export default function FeatureDiscoveryPage() {
    const { props } = usePage<PageProps>();
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const { currentUrl } = useCurrentUrl();
    const [search, setSearch] = useState('');
    const [selectedGroup, setSelectedGroup] = useState('all');
    const [pendingPinHref, setPendingPinHref] = useState<string | null>(null);
    const [navigatingHref, setNavigatingHref] = useState<string | null>(null);
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const [copyingHref, setCopyingHref] = useState<string | null>(null);
    const [copiedHref, setCopiedHref] = useState<string | null>(null);
    const [, copyText] = useClipboard();
    const [branchGuideItem, setBranchGuideItem] = useState<ShortcutItem | null>(
        null,
    );
    const trackedView = useRef(false);

    const tenancy = props.tenancy ?? null;
    const activeWorkspace: WorkspaceSummary | null =
        tenancy?.workspaces?.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ??
        tenancy?.personalWorkspace ??
        null;
    const canCreateWorkspace =
        tenancy?.subscription?.businessWorkspace.canCreate ?? false;
    const navigationPreferences =
        props.uxPreferences?.navigation ?? DEFAULT_NAVIGATION_PREFERENCES;

    const groups = useMemo(
        () =>
            buildShortcutGroups(activeWorkspace, canCreateWorkspace, locale)
                .map((group) => ({
                    ...group,
                    items: group.items.filter(
                        (item) => item.href !== '/features',
                    ),
                }))
                .filter((group) => group.items.length > 0),
        [activeWorkspace, canCreateWorkspace, locale],
    );

    const availableItems = useMemo(
        () => groups.flatMap((group) => group.items),
        [groups],
    );
    const availableByHref = useMemo(
        () => new Map(availableItems.map((item) => [item.href, item] as const)),
        [availableItems],
    );
    const pinnedItems = navigationPreferences.pinned
        .map((href) => availableByHref.get(href))
        .filter((item): item is ShortcutItem => item !== undefined);
    const recentItems = navigationPreferences.recent
        .map((href) => availableByHref.get(href))
        .filter((item): item is ShortcutItem => item !== undefined)
        .slice(0, 6);
    const frequentItems = Object.entries(navigationPreferences.usage)
        .filter(([, count]) => Number.isSafeInteger(count) && count > 0)
        .sort((left, right) => right[1] - left[1])
        .map(([href]) => availableByHref.get(href))
        .filter((item): item is ShortcutItem => item !== undefined)
        .filter(
            (item, index, list) =>
                list.findIndex((candidate) => candidate.href === item.href) ===
                index,
        )
        .slice(0, 6);

    const searchTerm = normalizeSearchText(search, locale);
    const visibleGroups = useMemo(() => {
        return groups
            .filter(
                (group) =>
                    selectedGroup === 'all' || group.id === selectedGroup,
            )
            .map((group) => {
                if (!searchTerm) return group;
                const groupMatches = normalizeSearchText(
                    group.title + ' ' + group.description,
                    locale,
                ).includes(searchTerm);
                const items = group.items.filter((item) => {
                    const content = normalizeSearchText(
                        [
                            item.title,
                            item.description,
                            item.keywords ?? '',
                        ].join(' '),
                        locale,
                    );
                    return groupMatches || content.includes(searchTerm);
                });
                return { ...group, items };
            })
            .filter((group) => group.items.length > 0);
    }, [groups, locale, searchTerm, selectedGroup]);

    const visibleItemCount = visibleGroups.reduce(
        (total, group) => total + group.items.length,
        0,
    );
    const formattedVisibleItemCount = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    ).format(visibleItemCount);

    const isActive = useCallback(
        (href: string) =>
            currentUrl === href || currentUrl.startsWith(href + '/'),
        [currentUrl],
    );

    useEffect(() => {
        if (trackedView.current) return;
        trackedView.current = true;
        recordPlatformFeatureUse(
            'experience',
            'experience.feature_discovery.view',
        );
    }, []);

    function handleFeatureOpen(
        event: MouseEvent<Element>,
        item: ShortcutItem,
    ): void {
        if (
            item.requiresActiveBranch &&
            activeWorkspace !== null &&
            activeWorkspace.active_branches_count === 0
        ) {
            event.preventDefault();
            setBranchGuideItem(item);
            setBranchGuideOpen(true);
            return;
        }

        recordNavigationShortcutUse(item.href);
    }

    async function togglePin(item: ShortcutItem): Promise<void> {
        if (pendingPinHref !== null) return;

        const isPinned = navigationPreferences.pinned.includes(item.href);
        setPendingPinHref(item.href);

        try {
            const saved = await setNavigationShortcutPinned(
                item.href,
                !isPinned,
            );

            if (!saved) {
                toast.error(translate(locale, 'featureDiscovery.pinFailed'));
                return;
            }

            recordPlatformFeatureUse(
                'experience',
                isPinned
                    ? 'experience.feature_discovery.unpin'
                    : 'experience.feature_discovery.pin',
            );
            toast.success(
                translate(
                    locale,
                    isPinned
                        ? 'featureDiscovery.unpinSaved'
                        : 'featureDiscovery.pinSaved',
                ),
            );
            router.reload({
                only: ['uxPreferences'],
            });
        } finally {
            setPendingPinHref(null);
        }
    }

    function resolveInternalShareUrl(href: string): string | null {
        if (
            !href.startsWith('/') ||
            href.startsWith('//') ||
            href.includes('\\')
        ) {
            return null;
        }

        try {
            const origin = window.location.origin;
            const url = new URL(href, origin);

            return url.origin === origin ? url.toString() : null;
        } catch {
            return null;
        }
    }

    async function copyShortcutLink(item: ShortcutItem): Promise<void> {
        if (copyingHref !== null) return;

        const shareUrl = resolveInternalShareUrl(item.href);

        if (!shareUrl) {
            toast.error(translate(locale, 'featureDiscovery.copyFailed'));

            return;
        }

        setCopyingHref(item.href);

        try {
            const copied = await copyText(shareUrl);

            if (!copied) {
                setCopiedHref(null);
                toast.error(translate(locale, 'featureDiscovery.copyFailed'));

                return;
            }

            setCopiedHref(item.href);
            toast.success(translate(locale, 'featureDiscovery.linkCopied'));
        } finally {
            setCopyingHref(null);
        }
    }

    function renderShortcutCard(item: ShortcutItem) {
        const Icon = item.icon;
        const pinned = navigationPreferences.pinned.includes(item.href);
        const usageCount = navigationPreferences.usage[item.href] ?? 0;
        const pinPending = pendingPinHref === item.href;
        const active = isActive(item.href);
        const navigating = navigatingHref === item.href;

        return (
            <article
                key={item.href}
                className={`flex min-w-0 items-start gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm transition-[border-color,background-color,box-shadow] hover:border-primary/40 hover:shadow-md ${navigating ? 'border-primary/60 bg-primary/[0.04] shadow-md ring-1 ring-primary/20' : ''}`}
                data-navigating={navigating ? 'true' : undefined}
                aria-busy={navigating}
            >
                <span
                    className={`flex size-11 shrink-0 items-center justify-center rounded-xl transition-colors ${navigating ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary'}`}
                >
                    {navigating ? (
                        <LoaderCircle
                            className="size-5 animate-spin"
                            aria-hidden="true"
                        />
                    ) : (
                        <Icon className="size-5" aria-hidden="true" />
                    )}
                </span>
                <div className="min-w-0 flex-1">
                    <Link
                        href={item.href}
                        prefetch={
                            !item.requiresActiveBranch ||
                            (activeWorkspace?.active_branches_count ?? 0) > 0
                        }
                        onClick={(event) => handleFeatureOpen(event, item)}
                        onStart={() => setNavigatingHref(item.href)}
                        onFinish={() =>
                            setNavigatingHref((current) =>
                                current === item.href ? null : current,
                            )
                        }
                        aria-current={active ? 'page' : undefined}
                        aria-busy={navigating}
                        className="inline-flex min-h-11 items-center gap-2 rounded-sm text-sm font-semibold outline-none hover:text-primary focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        {item.title}
                        {navigating ? (
                            <span className="inline-flex items-center gap-1 text-xs font-medium text-primary">
                                <LoaderCircle
                                    className="size-3.5 animate-spin"
                                    aria-hidden="true"
                                />
                                {translate(
                                    locale,
                                    'featureDiscovery.navigating',
                                )}
                            </span>
                        ) : null}
                    </Link>
                    {navigating ? (
                        <span
                            className="sr-only"
                            role="status"
                            aria-live="polite"
                        >
                            {translate(locale, 'featureDiscovery.navigating')}
                        </span>
                    ) : null}
                    {item.description ? (
                        <p className="mt-1 text-xs leading-6 text-muted-foreground">
                            {item.description}
                        </p>
                    ) : null}
                    {usageCount > 0 ? (
                        <p className="mt-2 text-[11px] text-muted-foreground">
                            {translate(locale, 'featureDiscovery.openCount', {
                                count: new Intl.NumberFormat(
                                    locale === 'fa' ? 'fa-IR' : locale,
                                ).format(usageCount),
                            })}
                        </p>
                    ) : null}
                </div>
                <div className="flex shrink-0 items-center gap-1">
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-11"
                        disabled={copyingHref !== null}
                        aria-busy={copyingHref === item.href}
                        aria-label={translate(
                            locale,
                            'featureDiscovery.copyLink',
                        )}
                        onClick={() => void copyShortcutLink(item)}
                    >
                        {copiedHref === item.href ? (
                            <Check className="size-4" aria-hidden="true" />
                        ) : (
                            <Copy className="size-4" aria-hidden="true" />
                        )}
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-11 shrink-0"
                        disabled={pendingPinHref !== null}
                        aria-busy={pinPending}
                        aria-pressed={pinned}
                        aria-label={translate(
                            locale,
                            pinned
                                ? 'featureDiscovery.unpin'
                                : 'featureDiscovery.pin',
                        )}
                        onClick={() => void togglePin(item)}
                    >
                        {pinPending ? (
                            <span
                                className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                                aria-hidden="true"
                            />
                        ) : pinned ? (
                            <PinOff className="size-4" aria-hidden="true" />
                        ) : (
                            <Pin className="size-4" aria-hidden="true" />
                        )}
                    </Button>
                </div>
            </article>
        );
    }

    return (
        <>
            <Head title={translate(locale, 'featureDiscovery.title')} />
            <main className="space-y-6" dir={direction}>
                <PageContextHeader
                                    title={<>{translate(locale, 'featureDiscovery.title')}</>}
                                    description={<>{translate(
                                                    locale,
                                                    'featureDiscovery.description',
                                                )}</>}
                                    dataTourTarget="general-overview"
                                    actions={<>
                <div className="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                                        <div className="min-w-0">
                                            <div className="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-primary">
                                                <Sparkles
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {translate(locale, 'featureDiscovery.title')}
                                            </div>
                                            
                                            
                                            <p className="mt-3 text-xs text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    'featureDiscovery.scopeLabel',
                                                )}
                                                {activeWorkspace ? (
                                                    <span className="ms-2 font-semibold text-foreground">
                                                        {activeWorkspace.name}
                                                    </span>
                                                ) : null}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2 rounded-2xl bg-muted/70 px-4 py-3">
                                            <Grid3X3
                                                className="size-5 text-primary"
                                                aria-hidden="true"
                                            />
                                            <div>
                                                <p className="text-xl font-black tabular-nums">
                                                    {new Intl.NumberFormat(
                                                        locale === 'fa' ? 'fa-IR' : locale,
                                                    ).format(availableItems.length)}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'featureDiscovery.availableCount',
                                                        {
                                                            count: new Intl.NumberFormat(
                                                                locale === 'fa'
                                                                    ? 'fa-IR'
                                                                    : locale,
                                                            ).format(availableItems.length),
                                                        },
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <div
                                        className="mt-6 flex flex-col gap-3 md:flex-row"
                                        data-lenya-tour-target="general-search"
                                    >
                                        <div className="relative min-w-0 flex-1">
                                            <Search
                                                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <Input
                                                value={search}
                                                onChange={(event) =>
                                                    setSearch(event.target.value)
                                                }
                                                placeholder={translate(
                                                    locale,
                                                    'featureDiscovery.searchPlaceholder',
                                                )}
                                                aria-label={translate(
                                                    locale,
                                                    'featureDiscovery.searchPlaceholder',
                                                )}
                                                className="h-11 ps-10"
                                            />
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                variant={
                                                    selectedGroup === 'all'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="min-h-11"
                                                aria-pressed={selectedGroup === 'all'}
                                                onClick={() => setSelectedGroup('all')}
                                            >
                                                {translate(
                                                    locale,
                                                    'featureDiscovery.allGroups',
                                                )}
                                            </Button>
                                            {groups.map((group) => (
                                                <Button
                                                    key={group.id}
                                                    type="button"
                                                    variant={
                                                        selectedGroup === group.id
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    size="sm"
                                                    className="min-h-11"
                                                    aria-pressed={selectedGroup === group.id}
                                                    onClick={() => setSelectedGroup(group.id)}
                                                >
                                                    {group.title}
                                                </Button>
                                            ))}
                                        </div>
                                    </div>
                </>}
                                ></PageContextHeader>

                <p
                    className="sr-only"
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    {translate(locale, 'featureDiscovery.visibleCount', {
                        count: formattedVisibleItemCount,
                    })}
                </p>

                {!searchTerm ? (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {pinnedItems.length > 0 ? (
                            <section
                                className="rounded-2xl border border-border bg-card p-4"
                                aria-labelledby="feature-discovery-pinned"
                                data-lenya-tour-target="general-guides"
                            >
                                <h2
                                    id="feature-discovery-pinned"
                                    className="mb-3 flex items-center gap-2 text-sm font-bold"
                                >
                                    <Pin
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'featureDiscovery.pinnedHeading',
                                    )}
                                </h2>
                                <div className="grid gap-2">
                                    {pinnedItems.map(renderShortcutCard)}
                                </div>
                            </section>
                        ) : null}
                        {recentItems.length > 0 ? (
                            <section
                                className="rounded-2xl border border-border bg-card p-4"
                                aria-labelledby="feature-discovery-recent"
                            >
                                <h2
                                    id="feature-discovery-recent"
                                    className="mb-3 flex items-center gap-2 text-sm font-bold"
                                >
                                    <Clock3
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'featureDiscovery.recentHeading',
                                    )}
                                </h2>
                                <div className="grid gap-2">
                                    {recentItems.map(renderShortcutCard)}
                                </div>
                            </section>
                        ) : null}
                        {frequentItems.length > 0 ? (
                            <section
                                className="rounded-2xl border border-border bg-card p-4 lg:col-span-2"
                                aria-labelledby="feature-discovery-frequent"
                            >
                                <h2
                                    id="feature-discovery-frequent"
                                    className="mb-3 flex items-center gap-2 text-sm font-bold"
                                >
                                    <Zap
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'featureDiscovery.frequentHeading',
                                    )}
                                </h2>
                                <div className="grid gap-2 md:grid-cols-2">
                                    {frequentItems.map(renderShortcutCard)}
                                </div>
                            </section>
                        ) : null}
                    </div>
                ) : null}

                {visibleGroups.length > 0 ? (
                    <div className="space-y-7">
                        {visibleGroups.map((group: ShortcutGroup) => (
                            <section
                                key={group.id}
                                aria-labelledby={'feature-group-' + group.id}
                                className="space-y-3"
                            >
                                <div>
                                    <h2
                                        id={'feature-group-' + group.id}
                                        className="text-base font-bold"
                                    >
                                        {group.title}
                                    </h2>
                                    {group.description ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {group.description}
                                        </p>
                                    ) : null}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {group.items.map(renderShortcutCard)}
                                </div>
                            </section>
                        ))}
                    </div>
                ) : (
                    <section
                        className="rounded-2xl border border-dashed border-border px-5 py-12 text-center"
                        role="status"
                    >
                        <Compass
                            className="mx-auto size-9 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="mt-3 text-lg font-bold">
                            {translate(locale, 'featureDiscovery.emptyTitle')}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'featureDiscovery.emptyDescription',
                            )}
                        </p>
                    </section>
                )}

                {!activeWorkspace ? (
                    <p className="text-xs leading-6 text-muted-foreground">
                        {translate(locale, 'featureDiscovery.noWorkspace')}
                    </p>
                ) : null}
            </main>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                workspace={activeWorkspace}
                featureTitle={branchGuideItem?.title}
            />
        </>
    );
}
