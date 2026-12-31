import { Head, Link, usePage } from '@inertiajs/react';
import {
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import {
    Activity,
    Archive,
    ArrowLeft,
    ArrowRight,
    ArrowUpLeft,
    Building2,
    CalendarDays,
    Clock3,
    CircleUserRound,
    Search,
    ShieldCheck,
    Factory,
    FolderKanban,
    LoaderCircle,
    Pin,
    Users,
    Store,
    Trophy,
    Wallet,
    Workflow,
} from 'lucide-react';

import '../../css/dashboard-experience.css';
import '../../css/dashboard-profile.css';

import DashboardMeshGradient, {
    type DashboardBackgroundSettings,
} from '@/components/dashboard/mesh-gradient-background';

import UserActivityCalendar from '@/components/UserActivityCalendar';
import ProgressiveOnboardingChecklist from '@/components/progressive-onboarding-checklist';
import DashboardLayoutBuilder, {
    type DashboardLayoutItem,
    type DashboardLayoutValue,
} from '@/components/dashboard/dashboard-layout-builder';

import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import WorkspaceCard from '@/components/workspaces/core/WorkspaceCard';
import WorkspaceEmptyState from '@/components/workspaces/core/WorkspaceEmptyState';
import WorkspaceQuotaNotice from '@/components/workspaces/core/WorkspaceQuotaNotice';
import WorkspaceOwnershipRequests from '@/components/workspaces/core/WorkspaceOwnershipRequests';
import WorkspaceTenantSwitcher from '@/components/workspaces/core/WorkspaceTenantSwitcher';
import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import {
    recordNavigationShortcutUse,
    type NavigationShortcutPreferences,
} from '@/lib/navigation-preferences';
import type { User } from '@/types/auth';
import type { Tenancy, WorkspaceSummary } from '@/types';
import {
    formatLocaleDate,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type DashboardAchievement = {
    id: number;
    title: string;
    description: string;
    category: string;
    points: number;
    completedAt: string | null;
};

type MostActiveWorkspace = {
    id: number;
    name: string;
    family: string;
    profileName: string;
    icon: string;
    href: string;
    activityCount: number;
    activeDays: number;
    lastActivityAt: string;
};

type DashboardInsights = {
    businessWorkspaces: number;
    recentActivities: number;
    activeDays: number;
    completedMissions: number;
};

type DashboardProps = {
    dashboardBackground: DashboardBackgroundSettings;
    tenancy: Tenancy;
    auth: { user: User };
    userActivityTimezone?: string;
    achievements: DashboardAchievement[];
    mostActiveWorkspaces: MostActiveWorkspace[];
    dashboardInsights: DashboardInsights;
    locale?: string;
    uxPreferences?: {
        dashboardLayout?: DashboardLayoutValue;
        density?: 'comfortable' | 'compact';
        navigation?: NavigationShortcutPreferences;
    };
};
type WorkspaceFilter =
    | 'all'
    | 'commercial'
    | 'industrial'
    | 'contracting'
    | 'shared';

function normalizeWorkspaceSearchText(value: string, locale: string): string {
    return value
        .normalize('NFKC')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/\s+/g, ' ')
        .trim()
        .toLocaleLowerCase(locale === 'fa' ? 'fa-IR' : locale);
}

function workspaceFamily(workspace: WorkspaceSummary) {
    return (
        workspace.workspaceProfileFamily ??
        workspace.workspaceProfile?.family ??
        'commercial'
    );
}

function matchesWorkspaceSearch(
    workspace: WorkspaceSummary,
    search: string,
    locale: string,
) {
    if (!search) return true;

    return [
        workspace.name,
        workspace.organization?.name ?? '',
        workspace.ownerName ?? '',
        workspace.workspaceProfile?.name ?? '',
    ].some((value) =>
        normalizeWorkspaceSearchText(value, locale).includes(search),
    );
}

function StatCard({
    locale,
    title,
    value,
    icon,
    caption,
    tone,
}: {
    locale: string;
    title: string;
    value: number;
    icon: ReactNode;
    caption: string;
    tone: 'blue' | 'mint' | 'violet' | 'amber';
}) {
    return (
        <Card
            className={'dashboard-stat-card dashboard-stat-card--' + tone}
            data-dashboard-reveal
        >
            <CardContent className="flex items-center gap-4 p-5 sm:p-5">
                <div className="dashboard-stat-icon">{icon}</div>
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-1 text-2xl font-black tracking-tight tabular-nums">
                        {new Intl.NumberFormat(
                            locale === 'fa' ? 'fa-IR' : locale,
                        ).format(value)}
                    </p>
                    <p className="mt-1 text-[11px] text-muted-foreground">
                        {caption}
                    </p>
                </div>
            </CardContent>
        </Card>
    );
}

function WorkspaceGroup({
    locale,
    title,
    description,
    workspaces,
    kind,
}: {
    locale: string;
    title: string;
    description: string;
    workspaces: WorkspaceSummary[];
    kind:
        | 'personal'
        | 'commercial'
        | 'industrial'
        | 'contracting'
        | 'shared'
        | 'archived';
}) {
    const gridRef = useRef<HTMLDivElement | null>(null);
    const previousCardPositions = useRef(
        new Map<number, { left: number; top: number }>(),
    );

    useLayoutEffect(() => {
        const grid = gridRef.current;

        if (!grid) {
            previousCardPositions.current.clear();
            return;
        }

        const prefersReducedMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;
        const cards = Array.from(
            grid.querySelectorAll<HTMLElement>('[data-workspace-card-id]'),
        );
        const nextPositions = new Map<number, { left: number; top: number }>();

        cards.forEach((card, index) => {
            const workspaceId = Number(card.dataset.workspaceCardId);
            const bounds = card.getBoundingClientRect();
            const previous = previousCardPositions.current.get(workspaceId);

            nextPositions.set(workspaceId, {
                left: bounds.left,
                top: bounds.top,
            });

            if (
                prefersReducedMotion ||
                !Number.isFinite(workspaceId) ||
                typeof card.animate !== 'function'
            ) {
                return;
            }

            card.getAnimations().forEach((animation) => animation.cancel());

            const deltaX = previous ? previous.left - bounds.left : 0;
            const deltaY = previous ? previous.top - bounds.top : 0;
            const moved =
                previous && (Math.abs(deltaX) > 0.5 || Math.abs(deltaY) > 0.5);
            const keyframes: Keyframe[] = previous
                ? moved
                    ? [
                          {
                              transform: `translate3d(${deltaX}px, ${deltaY}px, 0)`,
                          },
                          { transform: 'translate3d(0, 0, 0)' },
                      ]
                    : []
                : [
                      {
                          opacity: 0,
                          transform: 'translate3d(0, 10px, 0) scale(0.985)',
                      },
                      {
                          opacity: 1,
                          transform: 'translate3d(0, 0, 0) scale(1)',
                      },
                  ];

            if (keyframes.length === 0) return;

            const animation = card.animate(keyframes, {
                duration: 380,
                delay: Math.min(index * 22, 132),
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                fill: 'both',
            });

            animation.onfinish = () => animation.cancel();
        });

        previousCardPositions.current = nextPositions;
    }, [workspaces]);

    return (
        <section
            className="dashboard-workspace-section space-y-4"
            data-dashboard-reveal
            aria-labelledby={kind + '-workspaces-title'}
            data-lenya-tour-target={
                kind === 'personal' ? 'dashboard-workspaces' : undefined
            }
        >
            <div className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div className="flex items-center gap-2">
                        <span className="dashboard-section-marker">
                            {kind === 'personal' ? (
                                <CircleUserRound
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : kind === 'commercial' ? (
                                <Store aria-hidden="true" className="size-4" />
                            ) : kind === 'industrial' ? (
                                <Factory
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : kind === 'contracting' ? (
                                <FolderKanban
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : kind === 'shared' ? (
                                <Users aria-hidden="true" className="size-4" />
                            ) : (
                                <Archive
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            )}
                        </span>
                        <h2
                            id={kind + '-workspaces-title'}
                            className="text-lg font-black tracking-tight"
                        >
                            {title}
                        </h2>
                    </div>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {description}
                    </p>
                </div>
                <span className="dashboard-count-pill">
                    {new Intl.NumberFormat(
                        locale === 'fa' ? 'fa-IR' : locale,
                    ).format(workspaces.length)}{' '}
                    {translate(locale, 'dashboard.workspace.unit')}
                </span>
            </div>

            {workspaces.length === 0 ? (
                <div className="dashboard-group-empty">
                    <p className="text-sm text-muted-foreground">
                        {translate(locale, 'dashboard.workspace.groupEmpty', {
                            title: title.toLocaleLowerCase(
                                locale === 'fa' ? 'fa-IR' : locale,
                            ),
                        })}
                    </p>
                </div>
            ) : (
                <div
                    ref={gridRef}
                    className="dashboard-workspace-grid grid gap-4 md:grid-cols-2 2xl:grid-cols-3"
                >
                    {workspaces.map((workspace) => (
                        <div
                            className="dashboard-workspace-card"
                            data-dashboard-reveal
                            data-workspace-card-id={workspace.id}
                            key={workspace.id}
                        >
                            <WorkspaceCard workspace={workspace} />
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}
function formatProfileDate(
    value: string | null | undefined,
    timezone: string,
    locale: string,
): string {
    if (!value) return '—';

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';

    return formatLocaleDate(date, locale, timezone) || '—';
}

function profileInitials(name: string): string {
    return (
        name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((part) => part.slice(0, 1))
            .join('') || 'L'
    );
}

function PersonalProfileCard({
    locale,
    user,
    timezone,
    achievements,
}: {
    locale: string;
    user: User;
    timezone: string;
    achievements: DashboardAchievement[];
}) {
    const [clock, setClock] = useState(() => new Date());
    const [selectedAchievementId, setSelectedAchievementId] = useState<
        number | null
    >(null);

    useEffect(() => {
        const interval = window.setInterval(() => setClock(new Date()), 60_000);
        return () => window.clearInterval(interval);
    }, []);

    const localTime = new Intl.DateTimeFormat(
        locale === 'fa' ? 'fa-IR' : locale,
        {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
        },
    ).format(clock);
    const selectedAchievement = achievements.find(
        (achievement) => achievement.id === selectedAchievementId,
    );

    return (
        <section
            className="dashboard-profile-card"
            aria-labelledby="dashboard-profile-title"
            data-dashboard-reveal
            data-lenya-tour-target="dashboard-profile"
        >
            <div className="dashboard-profile-heading">
                <span className="dashboard-profile-kicker">
                    <CircleUserRound aria-hidden="true" className="size-4" />
                    {translate(locale, 'dashboard.profile.kicker')}
                </span>
                <span className="dashboard-period-label">
                    {translate(locale, 'dashboard.profile.account')}
                </span>
            </div>

            <div className="dashboard-profile-identity">
                <div className="dashboard-profile-avatar" aria-hidden="true">
                    {user.avatar ? (
                        <img src={user.avatar} alt="" loading="lazy" />
                    ) : (
                        profileInitials(user.name)
                    )}
                </div>
                <div className="min-w-0">
                    <h1
                        id="dashboard-profile-title"
                        className="dashboard-profile-name"
                    >
                        {user.name}
                    </h1>
                    <p className="dashboard-profile-subtitle">
                        {translate(locale, 'dashboard.profile.subtitle')}
                    </p>
                </div>
            </div>

            <dl className="dashboard-profile-details">
                <div className="dashboard-profile-detail">
                    <dt>{translate(locale, 'dashboard.profile.email')}</dt>
                    <dd>
                        {user.email_verified_at
                            ? user.email
                            : translate(
                                  locale,
                                  'dashboard.profile.emailUnverified',
                              )}
                    </dd>
                </div>
                <div className="dashboard-profile-detail">
                    <dt>{translate(locale, 'dashboard.profile.joined')}</dt>
                    <dd>
                        {formatProfileDate(user.created_at, timezone, locale)}
                    </dd>
                </div>
                <div className="dashboard-profile-detail">
                    <dt>{translate(locale, 'dashboard.profile.localTime')}</dt>
                    <dd className="dashboard-profile-time">
                        <Clock3 aria-hidden="true" className="size-3.5" />
                        <time dateTime={clock.toISOString()}>{localTime}</time>
                        <span dir="ltr">{timezone}</span>
                    </dd>
                </div>
            </dl>

            <Link href="/settings/profile" className="dashboard-profile-edit">
                <CircleUserRound aria-hidden="true" className="size-4" />
                {translate(locale, 'dashboard.profile.edit')}
                <ArrowUpLeft aria-hidden="true" className="size-4" />
            </Link>

            <div className="dashboard-achievements">
                <div className="dashboard-achievements-heading">
                    <h2>{translate(locale, 'dashboard.achievements.title')}</h2>
                    <Link href="/missions">
                        {translate(locale, 'dashboard.achievements.all')}
                    </Link>
                </div>

                {achievements.length > 0 ? (
                    <>
                        <div className="dashboard-achievement-grid">
                            {achievements.map((achievement) => (
                                <button
                                    key={achievement.id}
                                    type="button"
                                    className="dashboard-achievement"
                                    title={
                                        achievement.description ||
                                        achievement.title
                                    }
                                    aria-pressed={
                                        selectedAchievementId === achievement.id
                                    }
                                    onClick={() =>
                                        setSelectedAchievementId((current) =>
                                            current === achievement.id
                                                ? null
                                                : achievement.id,
                                        )
                                    }
                                >
                                    <span className="dashboard-achievement-icon">
                                        <Trophy
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </span>
                                    <span className="dashboard-achievement-copy">
                                        <strong>{achievement.title}</strong>
                                        <small>
                                            {achievement.points > 0
                                                ? translate(
                                                      locale,
                                                      'dashboard.achievements.points',
                                                      {
                                                          count: new Intl.NumberFormat(
                                                              locale === 'fa'
                                                                  ? 'fa-IR'
                                                                  : locale,
                                                          ).format(
                                                              achievement.points,
                                                          ),
                                                      },
                                                  )
                                                : translate(
                                                      locale,
                                                      'dashboard.achievements.completed',
                                                  )}
                                        </small>
                                    </span>
                                </button>
                            ))}
                        </div>
                        {selectedAchievement && (
                            <div
                                className="dashboard-achievement-detail"
                                aria-live="polite"
                            >
                                <strong>{selectedAchievement.title}</strong>
                                <p>
                                    {selectedAchievement.description ||
                                        translate(
                                            locale,
                                            'dashboard.achievements.fallback',
                                        )}
                                </p>
                                <span>
                                    {translate(
                                        locale,
                                        'dashboard.achievements.completedAt',
                                    )}{' '}
                                    {formatProfileDate(
                                        selectedAchievement.completedAt,
                                        timezone,
                                        locale,
                                    )}
                                    {selectedAchievement.points > 0
                                        ? ' · ' +
                                          translate(
                                              locale,
                                              'dashboard.achievements.points',
                                              {
                                                  count: new Intl.NumberFormat(
                                                      locale === 'fa'
                                                          ? 'fa-IR'
                                                          : locale,
                                                  ).format(
                                                      selectedAchievement.points,
                                                  ),
                                              },
                                          )
                                        : ''}
                                </span>
                            </div>
                        )}
                    </>
                ) : (
                    <div className="dashboard-achievements-empty" role="status">
                        {translate(locale, 'dashboard.achievements.empty')}
                    </div>
                )}
            </div>
        </section>
    );
}

function MostActiveWorkspaces({
    locale,
    workspaces,
    timezone,
}: {
    locale: string;
    workspaces: MostActiveWorkspace[];
    timezone: string;
}) {
    return (
        <section
            className="dashboard-most-active"
            aria-labelledby="most-active-workspaces-title"
            data-dashboard-reveal
        >
            <div className="dashboard-section-heading">
                <div>
                    <span className="dashboard-section-kicker">
                        <Activity aria-hidden="true" className="size-4" />
                        {translate(locale, 'dashboard.active.kicker')}
                    </span>
                    <h2 id="most-active-workspaces-title">
                        {translate(locale, 'dashboard.active.title')}
                    </h2>
                    <p>{translate(locale, 'dashboard.active.description')}</p>
                </div>
                <span className="dashboard-period-label">
                    {translate(locale, 'dashboard.active.range')}
                </span>
            </div>

            {workspaces.length > 0 ? (
                <div className="dashboard-active-workspace-grid">
                    {workspaces.map((workspace) => {
                        const Icon =
                            workspace.family === 'industrial'
                                ? Factory
                                : workspace.family === 'contracting'
                                  ? FolderKanban
                                  : Store;

                        return (
                            <article
                                className="dashboard-active-workspace"
                                key={workspace.id}
                            >
                                <div className="dashboard-active-workspace-top">
                                    <span className="dashboard-active-workspace-icon">
                                        <Icon
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </span>
                                    <div className="dashboard-active-workspace-copy">
                                        <h3>{workspace.name}</h3>
                                        <p>{workspace.profileName}</p>
                                    </div>
                                </div>
                                <div className="dashboard-active-workspace-stats">
                                    <div className="dashboard-active-workspace-stat">
                                        <span>
                                            {translate(
                                                locale,
                                                'dashboard.active.count',
                                            )}
                                        </span>
                                        <strong>
                                            {new Intl.NumberFormat(
                                                locale === 'fa'
                                                    ? 'fa-IR'
                                                    : locale,
                                            ).format(workspace.activityCount)}
                                        </strong>
                                    </div>
                                    <div className="dashboard-active-workspace-stat">
                                        <span>
                                            {translate(
                                                locale,
                                                'dashboard.active.days',
                                            )}
                                        </span>
                                        <strong>
                                            {new Intl.NumberFormat(
                                                locale === 'fa'
                                                    ? 'fa-IR'
                                                    : locale,
                                            ).format(workspace.activeDays)}
                                        </strong>
                                    </div>
                                </div>
                                <p className="dashboard-active-workspace-last">
                                    {translate(
                                        locale,
                                        'dashboard.active.lastActivity',
                                    )}{' '}
                                    {formatProfileDate(
                                        workspace.lastActivityAt,
                                        timezone,
                                        locale,
                                    )}
                                </p>
                                <Link
                                    href={workspace.href}
                                    className="dashboard-active-workspace-link"
                                >
                                    {translate(
                                        locale,
                                        'dashboard.active.enter',
                                    )}
                                    <ArrowLeft
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                            </article>
                        );
                    })}
                </div>
            ) : (
                <div className="dashboard-active-workspace-empty" role="status">
                    <Building2
                        aria-hidden="true"
                        className="mx-auto size-7 text-muted-foreground"
                    />
                    <strong>
                        {translate(locale, 'dashboard.active.emptyTitle')}
                    </strong>
                    <p>
                        {translate(locale, 'dashboard.active.emptyDescription')}
                    </p>
                </div>
            )}
        </section>
    );
}

function DashboardInsights({
    insights,
    locale,
}: {
    insights: DashboardInsights;
    locale: string;
}) {
    return (
        <section
            className="space-y-4"
            aria-labelledby="dashboard-insights-title"
            data-dashboard-reveal
        >
            <div className="dashboard-section-heading">
                <div>
                    <span className="dashboard-section-kicker">
                        <Activity aria-hidden="true" className="size-4" />
                        {translate(locale, 'dashboard.insights.kicker')}
                    </span>
                    <h2 id="dashboard-insights-title">
                        {translate(locale, 'dashboard.insights.title')}
                    </h2>
                </div>
                <span className="dashboard-period-label">
                    {translate(locale, 'dashboard.insights.period')}
                </span>
            </div>
            <div className="dashboard-insights-grid grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                <StatCard
                    locale={locale}
                    title={translate(
                        locale,
                        'dashboard.insights.workspaces.title',
                    )}
                    value={insights.businessWorkspaces}
                    caption={translate(
                        locale,
                        'dashboard.insights.workspaces.caption',
                    )}
                    tone="blue"
                    icon={<Building2 aria-hidden="true" className="size-5" />}
                />
                <StatCard
                    locale={locale}
                    title={translate(
                        locale,
                        'dashboard.insights.activities.title',
                    )}
                    value={insights.recentActivities}
                    caption={translate(
                        locale,
                        'dashboard.insights.activities.caption',
                    )}
                    tone="mint"
                    icon={<Activity aria-hidden="true" className="size-5" />}
                />
                <StatCard
                    locale={locale}
                    title={translate(locale, 'dashboard.insights.days.title')}
                    value={insights.activeDays}
                    caption={translate(
                        locale,
                        'dashboard.insights.days.caption',
                    )}
                    tone="violet"
                    icon={
                        <CalendarDays aria-hidden="true" className="size-5" />
                    }
                />
                <StatCard
                    locale={locale}
                    title={translate(
                        locale,
                        'dashboard.insights.missions.title',
                    )}
                    value={insights.completedMissions}
                    caption={translate(
                        locale,
                        'dashboard.insights.missions.caption',
                    )}
                    tone="amber"
                    icon={<Trophy aria-hidden="true" className="size-5" />}
                />
            </div>
        </section>
    );
}

function QuickAccess({
    locale,
    workspace,
    canCreateWorkspace,
    pinnedHrefs,
}: {
    locale: string;
    workspace: WorkspaceSummary | null;
    canCreateWorkspace: boolean;
    pinnedHrefs: string[];
}) {
    const [navigatingHref, setNavigatingHref] = useState<string | null>(null);
    const groups = buildShortcutGroups(workspace, canCreateWorkspace, locale);
    const allItems = groups.flatMap((group) => group.items);
    const globalPaths = [
        '/dashboard',
        '/ai',
        '/missions',
        '/settings/profile',
        '/settings/security',
        '/settings/appearance',
        '/plans',
        '/pricing',
        '/announcements',
        '/workspaces/business',
    ];
    const workspaceItems = allItems.filter(
        (item) =>
            !globalPaths.includes(item.href) &&
            (!item.requiresActiveBranch ||
                (workspace?.active_branches_count ?? 0) > 0),
    );
    const globalPriority = [
        '/ai',
        '/missions',
        '/settings/profile',
        '/plans',
        '/workspaces/business',
    ];
    const globalItems = globalPriority
        .map((href) => allItems.find((item) => item.href === href))
        .filter((item): item is ShortcutItem => item !== undefined);
    const uniqueItems = [...workspaceItems, ...globalItems].filter(
        (item, index, collection) =>
            collection.findIndex(
                (candidate) => candidate.href === item.href,
            ) === index,
    );
    const items = uniqueItems
        .filter((item) => !pinnedHrefs.includes(item.href))
        .slice(0, 9);
    const pinnedItems = pinnedHrefs
        .map((href) => allItems.find((item) => item.href === href))
        .filter((item): item is ShortcutItem => item !== undefined)
        .filter(
            (item) =>
                !item.requiresActiveBranch ||
                (workspace?.active_branches_count ?? 0) > 0,
        )
        .slice(0, 12);

    function renderShortcutLink(item: ShortcutItem, pinned = false) {
        const Icon = item.icon;
        const navigating = navigatingHref === item.href;

        return (
            <Link
                className={`dashboard-quick-link ${pinned ? 'dashboard-pinned-operation' : ''} ${navigating ? 'is-navigating border border-primary/50 bg-primary/[0.04] shadow-sm ring-1 ring-primary/20' : ''}`}
                data-navigating={navigating ? 'true' : undefined}
                href={item.href}
                key={item.href}
                onStart={() => {
                    setNavigatingHref(item.href);
                    recordNavigationShortcutUse(item.href);
                }}
                onFinish={() =>
                    setNavigatingHref((current) =>
                        current === item.href ? null : current,
                    )
                }
                aria-busy={navigating}
            >
                <span className="dashboard-quick-link-icon">
                    {navigating ? (
                        <LoaderCircle
                            aria-hidden="true"
                            className="size-4 animate-spin"
                        />
                    ) : (
                        <Icon aria-hidden="true" className="size-4" />
                    )}
                </span>
                <span className="dashboard-quick-link-copy">
                    <strong>{item.title}</strong>
                    <small>
                        {navigating
                            ? translate(locale, 'featureDiscovery.navigating')
                            : item.description}
                    </small>
                </span>
            </Link>
        );
    }

    return (
        <>
            {pinnedItems.length > 0 ? (
                <section
                    className="space-y-4 rounded-3xl border border-primary/15 bg-primary/[0.025] p-4 sm:p-5"
                    aria-labelledby="dashboard-pinned-operations-title"
                    data-dashboard-reveal
                    data-lenya-tour-target="dashboard-pinned-operations"
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <h3
                                id="dashboard-pinned-operations-title"
                                className="flex items-center gap-2 text-lg font-bold"
                            >
                                <Pin
                                    aria-hidden="true"
                                    className="size-4 text-primary"
                                />
                                {translate(locale, 'dashboard.pinned.title')}
                            </h3>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                {translate(
                                    locale,
                                    'dashboard.pinned.description',
                                )}
                            </p>
                        </div>
                        <Link
                            href="/features"
                            className="inline-flex min-h-11 items-center text-sm font-semibold text-primary outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            {translate(locale, 'dashboard.pinned.manage')}
                        </Link>
                    </div>
                    <div className="dashboard-quick-link-grid">
                        {pinnedItems.map((item) =>
                            renderShortcutLink(item, true),
                        )}
                    </div>
                </section>
            ) : null}
            <section
                className="dashboard-quick-access"
                aria-labelledby="dashboard-quick-access-title"
                data-dashboard-reveal
            >
                <div className="dashboard-section-heading">
                    <div>
                        <span className="dashboard-section-kicker">
                            <Workflow aria-hidden="true" className="size-4" />
                            {translate(locale, 'dashboard.quick.kicker')}
                        </span>
                        <h2 id="dashboard-quick-access-title">
                            {translate(locale, 'dashboard.quick.title')}
                        </h2>
                        <p>
                            {translate(locale, 'dashboard.quick.description')}
                        </p>
                    </div>
                </div>
                <div className="dashboard-quick-link-grid">
                    {items.map((item) => renderShortcutLink(item))}
                </div>
            </section>
        </>
    );
}

export default function Dashboard() {
    const {
        tenancy,
        userActivityTimezone,
        auth,
        achievements,
        mostActiveWorkspaces,
        dashboardInsights,
        locale: localePreference,
        uxPreferences,
        dashboardBackground,
    } = usePage<DashboardProps>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const localeNumber = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const [workspaceFilter, setWorkspaceFilter] =
        useState<WorkspaceFilter>('all');
    const [workspaceSearch, setWorkspaceSearch] = useState('');
    const [workspaceSort, setWorkspaceSort] = useState<'name' | 'branches'>(
        'name',
    );

    const workspaces = tenancy.workspaces ?? [];
    const archivedWorkspaces = tenancy.archivedWorkspaces ?? [];
    const subscription = tenancy.subscription;
    const quota = subscription?.businessWorkspace;
    const personal = useMemo(
        () =>
            tenancy.personalWorkspace
                ? [tenancy.personalWorkspace]
                : workspaces.filter(
                      (workspace) => workspace.type === 'personal',
                  ),
        [tenancy.personalWorkspace, workspaces],
    );
    const business = useMemo(
        () => workspaces.filter((workspace) => workspace.type === 'business'),
        [workspaces],
    );
    const normalizedWorkspaceSearch = normalizeWorkspaceSearchText(
        workspaceSearch,
        locale,
    );
    const filteredPersonal = useMemo(
        () =>
            personal.filter((workspace) =>
                matchesWorkspaceSearch(
                    workspace,
                    normalizedWorkspaceSearch,
                    locale,
                ),
            ),
        [personal, normalizedWorkspaceSearch],
    );
    const collaborativeBusiness = useMemo(
        () =>
            business.filter((workspace) => workspace.isCollaborative === true),
        [business],
    );
    const filteredSharedBusiness = useMemo(
        () =>
            [...collaborativeBusiness]
                .filter((workspace) =>
                    matchesWorkspaceSearch(
                        workspace,
                        normalizedWorkspaceSearch,
                        locale,
                    ),
                )
                .sort((a, b) =>
                    workspaceSort === 'branches'
                        ? b.branches_count - a.branches_count ||
                          a.name.localeCompare(b.name, locale)
                        : a.name.localeCompare(b.name, locale),
                ),
        [collaborativeBusiness, normalizedWorkspaceSearch, workspaceSort],
    );
    const filteredBusiness = useMemo(() => {
        let result =
            workspaceFilter === 'all'
                ? business.filter(
                      (workspace) => workspace.isCollaborative !== true,
                  )
                : workspaceFilter === 'shared'
                  ? collaborativeBusiness
                  : business.filter(
                        (workspace) =>
                            workspace.isCollaborative !== true &&
                            workspaceFamily(workspace) === workspaceFilter,
                    );

        result = result.filter((workspace) =>
            matchesWorkspaceSearch(
                workspace,
                normalizedWorkspaceSearch,
                locale,
            ),
        );

        return [...result].sort((a, b) =>
            workspaceSort === 'branches'
                ? b.branches_count - a.branches_count ||
                  a.name.localeCompare(b.name, locale)
                : a.name.localeCompare(b.name, locale),
        );
    }, [
        business,
        collaborativeBusiness,
        workspaceFilter,
        normalizedWorkspaceSearch,
        workspaceSort,
    ]);
    const familyWorkspaces = useMemo(
        () => ({
            commercial: filteredBusiness.filter(
                (workspace) => workspaceFamily(workspace) === 'commercial',
            ),
            industrial: filteredBusiness.filter(
                (workspace) => workspaceFamily(workspace) === 'industrial',
            ),
            contracting: filteredBusiness.filter(
                (workspace) => workspaceFamily(workspace) === 'contracting',
            ),
        }),
        [filteredBusiness],
    );
    const familyCounts = useMemo(
        () => ({
            commercial: business.filter(
                (workspace) =>
                    workspace.isCollaborative !== true &&
                    workspaceFamily(workspace) === 'commercial',
            ).length,
            industrial: business.filter(
                (workspace) =>
                    workspace.isCollaborative !== true &&
                    workspaceFamily(workspace) === 'industrial',
            ).length,
            contracting: business.filter(
                (workspace) =>
                    workspace.isCollaborative !== true &&
                    workspaceFamily(workspace) === 'contracting',
            ).length,
        }),
        [business],
    );
    const totalWorkspaceCount = personal.length + business.length;
    const hasActiveWorkspaceFilters =
        workspaceFilter !== 'all' || normalizedWorkspaceSearch.length > 0;
    const visibleWorkspaceCount =
        filteredPersonal.length +
        filteredBusiness.length +
        (workspaceFilter === 'all' ? filteredSharedBusiness.length : 0);
    const canCreate = quota?.canCreate ?? false;
    const activeWorkspace =
        tenancy.workspaces.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ??
        tenancy.personalWorkspace ??
        null;

    const dashboardLayoutItems: DashboardLayoutItem[] = [
        {
            id: 'profile-card',
            label: translate(locale, 'dashboard.layout.widget.profile'),
            content: (
                <PersonalProfileCard
                    locale={locale}
                    user={auth.user}
                    timezone={userActivityTimezone ?? 'UTC'}
                    achievements={achievements ?? []}
                />
            ),
            span: 'half',
            canHide: false,
        },
        {
            id: 'activity-calendar',
            label: translate(locale, 'dashboard.layout.widget.activity'),
            content: (
                <UserActivityCalendar
                    key={tenancy.currentTenant?.id ?? 'none'}
                    initialTimezone={userActivityTimezone ?? 'UTC'}
                />
            ),
            span: 'half',
            canHide: true,
        },
        {
            id: 'onboarding-checklist',
            label: translate(locale, 'dashboard.layout.widget.onboarding'),
            content: <ProgressiveOnboardingChecklist />,
            span: 'full',
            canHide: true,
        },
        {
            id: 'most-active-workspaces',
            label: translate(locale, 'dashboard.layout.widget.active'),
            content: (
                <MostActiveWorkspaces
                    locale={locale}
                    workspaces={mostActiveWorkspaces ?? []}
                    timezone={userActivityTimezone ?? 'UTC'}
                />
            ),
            span: 'full',
            canHide: true,
        },
        {
            id: 'dashboard-insights',
            label: translate(locale, 'dashboard.layout.widget.insights'),
            content: (
                <DashboardInsights
                    locale={locale}
                    insights={
                        dashboardInsights ?? {
                            businessWorkspaces: 0,
                            recentActivities: 0,
                            activeDays: 0,
                            completedMissions: 0,
                        }
                    }
                />
            ),
            span: 'full',
            canHide: true,
        },
        {
            id: 'quick-access',
            label: translate(locale, 'dashboard.layout.widget.quickAccess'),
            content: (
                <QuickAccess
                    locale={locale}
                    workspace={activeWorkspace}
                    canCreateWorkspace={canCreate}
                    pinnedHrefs={uxPreferences?.navigation?.pinned ?? []}
                />
            ),
            span: 'full',
            canHide: true,
        },
    ];

    useEffect(() => {
        const root = document.querySelector<HTMLElement>(
            '.dashboard-experience',
        );
        const motionPreference = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );

        const showAll = () => {
            root?.querySelectorAll<HTMLElement>(
                '[data-dashboard-reveal]',
            ).forEach((element) => {
                element.classList.add('is-dashboard-visible');
            });
        };

        if (
            !root ||
            motionPreference.matches ||
            !('IntersectionObserver' in window)
        ) {
            showAll();
            return;
        }

        const tracked = new WeakSet<HTMLElement>();
        let scheduledFrame = 0;

        const observer = new IntersectionObserver(
            (entries, currentObserver) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-dashboard-visible');
                    currentObserver.unobserve(entry.target);
                });
            },
            {
                threshold: 0.08,
                rootMargin: '0px 0px 420px 0px',
            },
        );

        const observeNewItems = () => {
            scheduledFrame = 0;
            const pending = Array.from(
                root.querySelectorAll<HTMLElement>(
                    '[data-dashboard-reveal]:not(.is-dashboard-visible)',
                ),
            ).filter((element) => !tracked.has(element));

            if (pending.length === 0) return;

            const rtl = window.getComputedStyle(root).direction === 'rtl';
            const positioned = pending
                .map((element) => {
                    const rect = element.getBoundingClientRect();
                    return {
                        element,
                        top: rect.top + window.scrollY,
                        left: rect.left + window.scrollX,
                        right: rect.right + window.scrollX,
                        height: rect.height,
                    };
                })
                .filter((item) => item.height > 0)
                .sort((a, b) => a.top - b.top);

            const rows: (typeof positioned)[] = [];
            for (const item of positioned) {
                const currentRow = rows[rows.length - 1];
                const anchor = currentRow?.[0];
                const tolerance = anchor
                    ? Math.max(
                          22,
                          Math.min(
                              46,
                              Math.min(anchor.height, item.height) * 0.28,
                          ),
                      )
                    : 22;

                if (!currentRow || item.top - anchor!.top > tolerance) {
                    rows.push([item]);
                } else {
                    currentRow.push(item);
                }
            }

            rows.forEach((row, rowIndex) => {
                row.sort((a, b) => (rtl ? b.right - a.right : a.left - b.left));
                row.forEach((item, columnIndex) => {
                    tracked.add(item.element);
                    item.element.style.setProperty(
                        '--dashboard-reveal-delay',
                        Math.min(rowIndex * 96 + columnIndex * 52, 620) + 'ms',
                    );
                    observer.observe(item.element);
                });
            });
        };

        const scheduleObserveNewItems = () => {
            if (scheduledFrame !== 0) return;
            scheduledFrame = window.requestAnimationFrame(observeNewItems);
        };

        document.documentElement.classList.add('dashboard-motion-ready');
        observeNewItems();

        // Filters, search and pagination can create new cards after the first
        // render. Observe those nodes too, instead of freezing the initial count.
        const mutations = new MutationObserver(scheduleObserveNewItems);
        mutations.observe(root, { childList: true, subtree: true });

        const handleMotionChange = (event: MediaQueryListEvent) => {
            if (!event.matches) return;
            document.documentElement.classList.remove('dashboard-motion-ready');
            observer.disconnect();
            mutations.disconnect();
            if (scheduledFrame !== 0) {
                window.cancelAnimationFrame(scheduledFrame);
                scheduledFrame = 0;
            }
            showAll();
        };

        motionPreference.addEventListener?.('change', handleMotionChange);

        return () => {
            observer.disconnect();
            mutations.disconnect();
            if (scheduledFrame !== 0) {
                window.cancelAnimationFrame(scheduledFrame);
            }
            motionPreference.removeEventListener?.(
                'change',
                handleMotionChange,
            );
            document.documentElement.classList.remove('dashboard-motion-ready');
        };
    }, []);

    const visibleGroups = useMemo(
        () => ({
            // The authenticated user's own personal workspace is a permanent
            // entry point and is never hidden by business-family filters.
            personal: filteredPersonal.length > 0 || !hasActiveWorkspaceFilters,
            commercial:
                (workspaceFilter === 'all' ||
                    workspaceFilter === 'commercial') &&
                (familyWorkspaces.commercial.length > 0 ||
                    !normalizedWorkspaceSearch),
            industrial:
                (workspaceFilter === 'all' ||
                    workspaceFilter === 'industrial') &&
                (familyWorkspaces.industrial.length > 0 ||
                    !normalizedWorkspaceSearch),
            contracting:
                (workspaceFilter === 'all' ||
                    workspaceFilter === 'contracting') &&
                (familyWorkspaces.contracting.length > 0 ||
                    !normalizedWorkspaceSearch),
            shared:
                (workspaceFilter === 'all' || workspaceFilter === 'shared') &&
                (filteredSharedBusiness.length > 0 ||
                    !normalizedWorkspaceSearch),
        }),
        [
            familyWorkspaces,
            filteredPersonal.length,
            filteredSharedBusiness.length,
            hasActiveWorkspaceFilters,
            normalizedWorkspaceSearch,
            workspaceFilter,
        ],
    );

    const filterOptions: {
        value: WorkspaceFilter;
        label: string;
        count: number;
    }[] = [
        {
            value: 'all',
            label: translate(locale, 'dashboard.workspace.filterAll'),
            count: business.length,
        },
        {
            value: 'commercial',
            label: translate(locale, 'dashboard.workspace.filterCommercial'),
            count: familyCounts.commercial,
        },
        {
            value: 'industrial',
            label: translate(locale, 'dashboard.workspace.filterIndustrial'),
            count: familyCounts.industrial,
        },
        {
            value: 'contracting',
            label: translate(locale, 'dashboard.workspace.filterContracting'),
            count: familyCounts.contracting,
        },
        {
            value: 'shared',
            label: translate(locale, 'dashboard.workspace.filterShared'),
            count: collaborativeBusiness.length,
        },
    ];

    return (
        <>
            <Head title={translate(locale, 'dashboard.title')} />
            <div
                dir={direction}
                className="dashboard-experience space-y-8 p-4 sm:p-6 lg:p-8"
                data-density={
                    uxPreferences?.density === 'compact'
                        ? 'compact'
                        : 'comfortable'
                }
            >
                <DashboardMeshGradient settings={dashboardBackground} />
                <section
                    aria-label={translate(
                        locale,
                        'dashboard.profile.activityAria',
                    )}
                    className="min-w-0"
                >
                    <DashboardLayoutBuilder
                        items={dashboardLayoutItems}
                        initialLayout={uxPreferences?.dashboardLayout}
                        locale={locale}
                    />
                </section>
                <Link
                    href="/club"
                    className="dashboard-club-entry"
                    onClick={() => recordNavigationShortcutUse('/club')}
                    data-dashboard-reveal
                >
                    <div className="dashboard-club-entry-inner">
                        <span className="dashboard-club-entry-icon">
                            <Trophy aria-hidden="true" className="size-7" />
                        </span>
                        <span className="dashboard-club-entry-copy">
                            <span className="dashboard-club-entry-meta">
                                <span className="dashboard-club-entry-eyebrow">
                                    {translate(
                                        locale,
                                        'club.dashboard.eyebrow',
                                    )}
                                </span>
                                <span className="dashboard-club-entry-access">
                                    {translate(locale, 'club.dashboard.access')}
                                </span>
                            </span>
                            <span className="dashboard-club-entry-title">
                                {translate(locale, 'club.dashboard.title')}
                            </span>
                            <span className="dashboard-club-entry-description">
                                {translate(
                                    locale,
                                    'club.dashboard.description',
                                )}
                            </span>
                            <span className="dashboard-club-entry-action">
                                {translate(locale, 'club.dashboard.action')}
                                {direction === 'rtl' ? (
                                    <ArrowLeft
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                ) : (
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                )}
                            </span>
                        </span>
                    </div>
                </Link>
                <section
                    className="dashboard-account-bar"
                    aria-label={translate(
                        locale,
                        'dashboard.workspace.accountLabel',
                    )}
                    data-dashboard-reveal
                >
                    <div className="dashboard-account-switcher">
                        <div className="dashboard-account-icon">
                            <Building2 aria-hidden="true" className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="dashboard-account-label">
                                {translate(
                                    locale,
                                    'dashboard.workspace.accountLabel',
                                )}
                            </p>
                            <WorkspaceTenantSwitcher
                                currentTenant={tenancy.currentTenant}
                                tenants={tenancy.tenants ?? []}
                            />
                        </div>
                    </div>

                    <div className="dashboard-plan-summary">
                        <div className="dashboard-plan-icon">
                            <Wallet aria-hidden="true" className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="dashboard-account-label">
                                {translate(
                                    locale,
                                    'dashboard.workspace.subscriptionLabel',
                                )}
                            </p>
                            <p className="mt-1 truncate text-sm font-bold text-foreground">
                                {subscription
                                    ? translate(
                                          locale,
                                          'dashboard.workspace.subscriptionSummary',
                                          {
                                              plan: subscription.plan.name,
                                              status: subscription.status,
                                          },
                                      )
                                    : translate(
                                          locale,
                                          'dashboard.workspace.subscriptionUnavailable',
                                      )}
                            </p>
                        </div>
                        <Link href="/plans" className="dashboard-plan-link">
                            {translate(locale, 'dashboard.workspace.plans')}{' '}
                            {direction === 'rtl' ? (
                                <ArrowLeft
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : (
                                <ArrowRight
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            )}
                        </Link>
                    </div>
                </section>

                <WorkspaceQuotaNotice
                    planName={subscription?.plan.name}
                    used={quota?.used ?? business.length}
                    limit={quota?.limit ?? null}
                    canCreate={canCreate}
                    mode={quota?.mode ?? 'none'}
                />

                <WorkspaceOwnershipRequests
                    transfers={tenancy.pendingOwnershipTransfers ?? []}
                    currentTenantId={tenancy.currentTenant?.id ?? null}
                />

                {totalWorkspaceCount === 0 ? (
                    <section id="workspaces">
                        <WorkspaceEmptyState
                            title={translate(
                                locale,
                                'dashboard.workspace.emptyTitle',
                            )}
                            description={
                                archivedWorkspaces.length > 0
                                    ? translate(
                                          locale,
                                          'dashboard.workspace.archivedDescription',
                                      )
                                    : canCreate
                                      ? translate(
                                            locale,
                                            'dashboard.workspace.createDescription',
                                        )
                                      : translate(
                                            locale,
                                            'dashboard.workspace.plansDescription',
                                        )
                            }
                            actionHref={
                                canCreate ? '/workspaces/business' : '/plans'
                            }
                            actionLabel={
                                canCreate
                                    ? translate(
                                          locale,
                                          'dashboard.workspace.createFirst',
                                      )
                                    : translate(
                                          locale,
                                          'dashboard.workspace.viewPlans',
                                      )
                            }
                        />
                    </section>
                ) : (
                    <section
                        id="workspaces"
                        className="dashboard-workspaces space-y-7"
                        data-dashboard-reveal
                        aria-labelledby="workspaces-heading"
                    >
                        <div className="dashboard-workspace-heading">
                            <div className="min-w-0">
                                <span className="dashboard-section-kicker">
                                    <Workflow
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {translate(
                                        locale,
                                        'dashboard.workspace.sectionLabel',
                                    )}
                                </span>
                                <h2
                                    id="workspaces-heading"
                                    className="mt-2 text-2xl font-black tracking-tight"
                                >
                                    {translate(
                                        locale,
                                        'dashboard.workspace.sectionTitle',
                                    )}
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    {translate(
                                        locale,
                                        'dashboard.workspace.sectionDescription',
                                    )}
                                </p>
                            </div>
                            <p
                                className="dashboard-results-count"
                                aria-live="polite"
                            >
                                {translate(
                                    locale,
                                    'dashboard.workspace.resultPrefix',
                                )}{' '}
                                <strong>
                                    {visibleWorkspaceCount.toLocaleString(
                                        locale === 'fa' ? 'fa-IR' : locale,
                                    )}
                                </strong>{' '}
                                {translate(locale, 'dashboard.workspace.unit')}
                            </p>
                        </div>

                        <div className="dashboard-workspace-toolbar">
                            <div className="dashboard-workspace-toolbar-main">
                                <label className="dashboard-search-field">
                                    <Search
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    <input
                                        type="search"
                                        dir={direction}
                                        value={workspaceSearch}
                                        onChange={(event) =>
                                            setWorkspaceSearch(
                                                event.target.value,
                                            )
                                        }
                                        placeholder={translate(
                                            locale,
                                            'dashboard.workspace.searchPlaceholder',
                                        )}
                                        aria-label={translate(
                                            locale,
                                            'dashboard.workspace.searchAria',
                                        )}
                                    />
                                </label>
                                <label className="dashboard-sort-field">
                                    <span>
                                        {translate(
                                            locale,
                                            'dashboard.workspace.sortLabel',
                                        )}
                                    </span>
                                    <select
                                        aria-label={translate(
                                            locale,
                                            'dashboard.workspace.sortAria',
                                        )}
                                        value={workspaceSort}
                                        onChange={(event) =>
                                            setWorkspaceSort(
                                                event.target.value as
                                                    | 'name'
                                                    | 'branches',
                                            )
                                        }
                                    >
                                        <option value="name">
                                            {translate(
                                                locale,
                                                'dashboard.workspace.sortName',
                                            )}
                                        </option>
                                        <option value="branches">
                                            {translate(
                                                locale,
                                                'dashboard.workspace.sortBranches',
                                            )}
                                        </option>
                                    </select>
                                </label>
                                {hasActiveWorkspaceFilters && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="dashboard-reset-filters"
                                        onClick={() => {
                                            setWorkspaceSearch('');
                                            setWorkspaceFilter('all');
                                            setWorkspaceSort('name');
                                        }}
                                    >
                                        {translate(
                                            locale,
                                            'dashboard.workspace.resetFilters',
                                        )}
                                    </Button>
                                )}
                            </div>

                            <div
                                className="dashboard-filter-list"
                                role="group"
                                aria-label={translate(
                                    locale,
                                    'dashboard.workspace.filterAria',
                                )}
                            >
                                {filterOptions.map((option) => (
                                    <button
                                        key={option.value}
                                        type="button"
                                        className="dashboard-filter-button"
                                        aria-pressed={
                                            workspaceFilter === option.value
                                        }
                                        onClick={() =>
                                            setWorkspaceFilter(option.value)
                                        }
                                    >
                                        {option.label}
                                        <span>
                                            {localeNumber.format(option.count)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>

                        {hasActiveWorkspaceFilters &&
                        visibleWorkspaceCount === 0 ? (
                            <div className="dashboard-no-results" role="status">
                                <div className="dashboard-no-results-icon">
                                    <Search
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </div>
                                <div>
                                    <h3>
                                        {translate(
                                            locale,
                                            'dashboard.workspace.noResultsTitle',
                                        )}
                                    </h3>
                                    <p>
                                        {translate(
                                            locale,
                                            'dashboard.workspace.noResultsDescription',
                                        )}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setWorkspaceSearch('');
                                        setWorkspaceFilter('all');
                                    }}
                                >
                                    {translate(
                                        locale,
                                        'dashboard.workspace.showAll',
                                    )}
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-8">
                                {visibleGroups.personal && (
                                    <WorkspaceGroup
                                        locale={locale}
                                        key="personal"
                                        kind="personal"
                                        title={translate(
                                            locale,
                                            'dashboard.workspace.personal.title',
                                        )}
                                        description={translate(
                                            locale,
                                            'dashboard.workspace.personal.description',
                                        )}
                                        workspaces={filteredPersonal}
                                    />
                                )}
                                {visibleGroups.commercial && (
                                    <WorkspaceGroup
                                        locale={locale}
                                        key="commercial"
                                        kind="commercial"
                                        title={translate(
                                            locale,
                                            'dashboard.workspace.commercial.title',
                                        )}
                                        description={translate(
                                            locale,
                                            'dashboard.workspace.commercial.description',
                                        )}
                                        workspaces={familyWorkspaces.commercial}
                                    />
                                )}
                                {visibleGroups.industrial && (
                                    <WorkspaceGroup
                                        locale={locale}
                                        key="industrial"
                                        kind="industrial"
                                        title={translate(
                                            locale,
                                            'dashboard.workspace.industrial.title',
                                        )}
                                        description={translate(
                                            locale,
                                            'dashboard.workspace.industrial.description',
                                        )}
                                        workspaces={familyWorkspaces.industrial}
                                    />
                                )}
                                {visibleGroups.contracting && (
                                    <WorkspaceGroup
                                        locale={locale}
                                        key="contracting"
                                        kind="contracting"
                                        title={translate(
                                            locale,
                                            'dashboard.workspace.contracting.title',
                                        )}
                                        description={translate(
                                            locale,
                                            'dashboard.workspace.contracting.description',
                                        )}
                                        workspaces={
                                            familyWorkspaces.contracting
                                        }
                                    />
                                )}
                                {visibleGroups.shared && (
                                    <WorkspaceGroup
                                        locale={locale}
                                        key="shared"
                                        kind="shared"
                                        title={translate(
                                            locale,
                                            'dashboard.workspace.shared.title',
                                        )}
                                        description={translate(
                                            locale,
                                            'dashboard.workspace.shared.description',
                                        )}
                                        workspaces={filteredSharedBusiness}
                                    />
                                )}
                            </div>
                        )}
                    </section>
                )}

                {archivedWorkspaces.length > 0 && (
                    <WorkspaceGroup
                        locale={locale}
                        key="archived"
                        kind="archived"
                        title={translate(
                            locale,
                            'dashboard.workspace.archived.title',
                        )}
                        description={translate(
                            locale,
                            'dashboard.workspace.archived.description',
                        )}
                        workspaces={archivedWorkspaces}
                    />
                )}

                <section
                    className="dashboard-security-note"
                    data-dashboard-reveal
                >
                    <span className="dashboard-security-icon">
                        <ShieldCheck aria-hidden="true" className="size-5" />
                    </span>
                    <div>
                        <h2>{translate(locale, 'dashboard.security.title')}</h2>
                        <p>
                            {translate(
                                locale,
                                'dashboard.security.description',
                            )}
                        </p>
                    </div>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'dashboard.breadcrumb' }],
};
