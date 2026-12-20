import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import {
    Activity,
    Archive,
    ArrowLeft,
    ArrowUpLeft,
    Building2,
    CalendarDays,
    Clock3,
    CircleUserRound,
    Search,
    ShieldCheck,
    Factory,
    FolderKanban,
    Users,
    Store,
    Trophy,
    Wallet,
    Workflow,
} from 'lucide-react';

import '../../css/dashboard-experience.css';
import '../../css/dashboard-profile.css';

import UserActivityCalendar from '@/components/UserActivityCalendar';
import ProgressiveOnboardingChecklist from '@/components/progressive-onboarding-checklist';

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
import type { User } from '@/types/auth';
import type { Tenancy, WorkspaceSummary } from '@/types';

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
    tenancy: Tenancy;
    auth: { user: User };
    userActivityTimezone?: string;
    achievements: DashboardAchievement[];
    mostActiveWorkspaces: MostActiveWorkspace[];
    dashboardInsights: DashboardInsights;
};
type WorkspaceFilter =
    | 'all'
    | 'commercial'
    | 'industrial'
    | 'contracting'
    | 'shared';

function matchesWorkspaceSearch(workspace: WorkspaceSummary, search: string) {
    if (!search) return true;

    return [
        workspace.name,
        workspace.organization?.name ?? '',
        workspace.ownerName ?? '',
        workspace.workspaceProfile?.name ?? '',
    ].some((value) => value.toLocaleLowerCase('fa-IR').includes(search));
}

function StatCard({
    title,
    value,
    icon,
    caption,
    tone,
}: {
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
                        {value.toLocaleString('fa-IR')}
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
    title,
    description,
    workspaces,
    kind,
}: {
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
    return (
        <section
            className="dashboard-workspace-section space-y-4"
            data-dashboard-reveal
            aria-labelledby={kind + '-workspaces-title'}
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
                    {workspaces.length.toLocaleString('fa-IR')} فضا
                </span>
            </div>

            {workspaces.length === 0 ? (
                <div className="dashboard-group-empty">
                    <p className="text-sm text-muted-foreground">
                        هنوز {title.toLocaleLowerCase('fa-IR')} ثبت نشده است.
                    </p>
                </div>
            ) : (
                <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    {workspaces.map((workspace) => (
                        <div
                            className="dashboard-workspace-card"
                            data-dashboard-reveal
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
): string {
    if (!value) return '—';

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';

    return new Intl.DateTimeFormat('fa-IR', {
        timeZone: timezone,
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(date);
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
    user,
    timezone,
    achievements,
}: {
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

    const localTime = new Intl.DateTimeFormat('fa-IR', {
        timeZone: timezone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(clock);
    const selectedAchievement = achievements.find(
        (achievement) => achievement.id === selectedAchievementId,
    );

    return (
        <section
            className="dashboard-profile-card"
            aria-labelledby="dashboard-profile-title"
            data-dashboard-reveal
        >
            <div className="dashboard-profile-heading">
                <span className="dashboard-profile-kicker">
                    <CircleUserRound aria-hidden="true" className="size-4" />
                    پروفایل شخصی
                </span>
                <span className="dashboard-period-label">حساب من</span>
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
                        نمای شخصی شما در اکوسیستم لنیا
                    </p>
                </div>
            </div>

            <dl className="dashboard-profile-details">
                <div className="dashboard-profile-detail">
                    <dt>ایمیل حساب</dt>
                    <dd>
                        {user.email_verified_at
                            ? user.email
                            : 'ایمیل هنوز تأیید نشده است'}
                    </dd>
                </div>
                <div className="dashboard-profile-detail">
                    <dt>عضویت از</dt>
                    <dd>{formatProfileDate(user.created_at, timezone)}</dd>
                </div>
                <div className="dashboard-profile-detail">
                    <dt>زمان محلی</dt>
                    <dd className="dashboard-profile-time">
                        <Clock3 aria-hidden="true" className="size-3.5" />
                        <time dateTime={clock.toISOString()}>{localTime}</time>
                        <span dir="ltr">{timezone}</span>
                    </dd>
                </div>
            </dl>

            <Link href="/settings/profile" className="dashboard-profile-edit">
                <CircleUserRound aria-hidden="true" className="size-4" />
                ویرایش پروفایل
                <ArrowUpLeft aria-hidden="true" className="size-4" />
            </Link>

            <div className="dashboard-achievements">
                <div className="dashboard-achievements-heading">
                    <h2>دستاوردهای کسب‌شده</h2>
                    <Link href="/missions">همه مأموریت‌ها</Link>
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
                                    aria-label={
                                        'نمایش دستاورد ' + achievement.title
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
                                                ? achievement.points.toLocaleString(
                                                      'fa-IR',
                                                  ) + ' امتیاز'
                                                : 'تکمیل‌شده'}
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
                                        'این مأموریت با موفقیت تکمیل شده است.'}
                                </p>
                                <span>
                                    تاریخ تکمیل:{' '}
                                    {formatProfileDate(
                                        selectedAchievement.completedAt,
                                        timezone,
                                    )}
                                    {selectedAchievement.points > 0
                                        ? ' · ' +
                                          selectedAchievement.points.toLocaleString(
                                              'fa-IR',
                                          ) +
                                          ' امتیاز'
                                        : ''}
                                </span>
                            </div>
                        )}
                    </>
                ) : (
                    <div className="dashboard-achievements-empty" role="status">
                        هنوز دستاورد تأییدشده‌ای در حساب شما ثبت نشده است. با
                        تکمیل مأموریت‌های لنیا، نشان‌های واقعی شما در این بخش
                        نمایش داده می‌شوند.
                    </div>
                )}
            </div>
        </section>
    );
}

function MostActiveWorkspaces({
    workspaces,
    timezone,
}: {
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
                        تمرکز فعالیت‌ها
                    </span>
                    <h2 id="most-active-workspaces-title">
                        فعال‌ترین فضاهای کسب‌وکار من
                    </h2>
                    <p>بر پایه اقدام‌های واقعی و موفق شما در ۳۰ روز گذشته.</p>
                </div>
                <span className="dashboard-period-label">۳۰ روز اخیر</span>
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
                                        <span>فعالیت معتبر</span>
                                        <strong>
                                            {workspace.activityCount.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </strong>
                                    </div>
                                    <div className="dashboard-active-workspace-stat">
                                        <span>روز فعال</span>
                                        <strong>
                                            {workspace.activeDays.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </strong>
                                    </div>
                                </div>
                                <p className="dashboard-active-workspace-last">
                                    آخرین فعالیت:{' '}
                                    {formatProfileDate(
                                        workspace.lastActivityAt,
                                        timezone,
                                    )}
                                </p>
                                <Link
                                    href={workspace.href}
                                    className="dashboard-active-workspace-link"
                                >
                                    ورود به فضای کسب‌وکار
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
                    <strong>هنوز فعالیتی برای رتبه‌بندی ثبت نشده است</strong>
                    <p>
                        پس از انجام اقدام‌های معتبر در فضاهای کسب‌وکاری که به آن‌ها
                        دسترسی دارید، فعال‌ترین فضاها در این قسمت نمایش داده
                        می‌شوند.
                    </p>
                </div>
            )}
        </section>
    );
}

function DashboardInsights({ insights }: { insights: DashboardInsights }) {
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
                        نمای عملکرد
                    </span>
                    <h2 id="dashboard-insights-title">بینش‌های حساب من</h2>
                </div>
                <span className="dashboard-period-label">
                    فعالیت ۳۰ روز اخیر
                </span>
            </div>
            <div className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                <StatCard
                    title="فضاهای کسب‌وکار مجاز"
                    value={insights.businessWorkspaces}
                    caption="فضاهای فعال با دسترسی معتبر"
                    tone="blue"
                    icon={<Building2 aria-hidden="true" className="size-5" />}
                />
                <StatCard
                    title="اقدام‌های معتبر"
                    value={insights.recentActivities}
                    caption="اقدام‌های ثبت‌شده توسط شما"
                    tone="mint"
                    icon={<Activity aria-hidden="true" className="size-5" />}
                />
                <StatCard
                    title="روزهای فعال"
                    value={insights.activeDays}
                    caption="روزهای دارای اقدام معتبر"
                    tone="violet"
                    icon={
                        <CalendarDays aria-hidden="true" className="size-5" />
                    }
                />
                <StatCard
                    title="مأموریت تکمیل‌شده"
                    value={insights.completedMissions}
                    caption="تکمیل‌های ثبت‌شده در حساب"
                    tone="amber"
                    icon={<Trophy aria-hidden="true" className="size-5" />}
                />
            </div>
        </section>
    );
}

function QuickAccess({
    workspace,
    canCreateWorkspace,
}: {
    workspace: WorkspaceSummary | null;
    canCreateWorkspace: boolean;
}) {
    const groups = buildShortcutGroups(workspace, canCreateWorkspace);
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
    const items = uniqueItems.slice(0, 9);

    return (
        <section
            className="dashboard-quick-access"
            aria-labelledby="dashboard-quick-access-title"
            data-dashboard-reveal
        >
            <div className="dashboard-section-heading">
                <div>
                    <span className="dashboard-section-kicker">
                        <Workflow aria-hidden="true" className="size-4" />
                        ابزارهای در دسترس
                    </span>
                    <h2 id="dashboard-quick-access-title">دسترسی سریع</h2>
                    <p>
                        میانبرها بر اساس مجوزهای فضای کاری فعال انتخاب شده‌اند.
                    </p>
                </div>
            </div>
            <div className="dashboard-quick-link-grid">
                {items.map((item) => {
                    const Icon = item.icon;

                    return (
                        <Link
                            className="dashboard-quick-link"
                            href={item.href}
                            key={item.href}
                        >
                            <span className="dashboard-quick-link-icon">
                                <Icon aria-hidden="true" className="size-4" />
                            </span>
                            <span className="dashboard-quick-link-copy">
                                <strong>{item.title}</strong>
                                <small>{item.description}</small>
                            </span>
                        </Link>
                    );
                })}
            </div>
        </section>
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
    } = usePage<DashboardProps>().props;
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
    const normalizedWorkspaceSearch = workspaceSearch
        .trim()
        .toLocaleLowerCase('fa-IR');
    const filteredPersonal = useMemo(
        () =>
            personal.filter((workspace) =>
                matchesWorkspaceSearch(workspace, normalizedWorkspaceSearch),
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
                    ),
                )
                .sort((a, b) =>
                    workspaceSort === 'branches'
                        ? b.branches_count - a.branches_count ||
                          a.name.localeCompare(b.name, 'fa')
                        : a.name.localeCompare(b.name, 'fa'),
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
                            (workspace.workspaceProfileFamily ??
                                workspace.workspaceProfile?.family ??
                                'commercial') === workspaceFilter,
                    );

        result = result.filter((workspace) =>
            matchesWorkspaceSearch(workspace, normalizedWorkspaceSearch),
        );

        return [...result].sort((a, b) =>
            workspaceSort === 'branches'
                ? b.branches_count - a.branches_count ||
                  a.name.localeCompare(b.name, 'fa')
                : a.name.localeCompare(b.name, 'fa'),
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
                (workspace) =>
                    (workspace.workspaceProfileFamily ??
                        workspace.workspaceProfile?.family ??
                        'commercial') === 'commercial',
            ),
            industrial: filteredBusiness.filter(
                (workspace) =>
                    (workspace.workspaceProfileFamily ??
                        workspace.workspaceProfile?.family) === 'industrial',
            ),
            contracting: filteredBusiness.filter(
                (workspace) =>
                    (workspace.workspaceProfileFamily ??
                        workspace.workspaceProfile?.family) === 'contracting',
            ),
        }),
        [filteredBusiness],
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
        ) ?? null;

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
        { value: 'all', label: 'همه فضاهای کسب‌وکاری', count: business.length },
        {
            value: 'commercial',
            label: 'تجاری',
            count: business.filter(
                (workspace) =>
                    (workspace.workspaceProfileFamily ??
                        workspace.workspaceProfile?.family ??
                        'commercial') === 'commercial',
            ).length,
        },
        {
            value: 'industrial',
            label: 'صنعتی',
            count: familyWorkspaces.industrial.length,
        },
        {
            value: 'contracting',
            label: 'پیمانکاری',
            count: business.filter(
                (workspace) =>
                    (workspace.workspaceProfileFamily ??
                        workspace.workspaceProfile?.family) === 'contracting',
            ).length,
        },
        {
            value: 'shared',
            label: 'مشارکتی',
            count: collaborativeBusiness.length,
        },
    ];

    return (
        <>
            <Head title="خانه Lenya" />
            <div
                dir="rtl"
                className="dashboard-experience space-y-8 p-4 sm:p-6 lg:p-8"
            >
                <section
                    className="dashboard-profile-activity-grid"
                    aria-label="پروفایل شخصی و تقویم فعالیت"
                >
                    <PersonalProfileCard
                        user={auth.user}
                        timezone={userActivityTimezone ?? 'UTC'}
                        achievements={achievements ?? []}
                    />
                    <UserActivityCalendar
                        key={tenancy.currentTenant?.id ?? 'none'}
                        initialTimezone={userActivityTimezone ?? 'UTC'}
                    />
                </section>

                <ProgressiveOnboardingChecklist />
                <MostActiveWorkspaces
                    workspaces={mostActiveWorkspaces ?? []}
                    timezone={userActivityTimezone ?? 'UTC'}
                />
                <DashboardInsights
                    insights={
                        dashboardInsights ?? {
                            businessWorkspaces: 0,
                            recentActivities: 0,
                            activeDays: 0,
                            completedMissions: 0,
                        }
                    }
                />
                <QuickAccess
                    workspace={activeWorkspace}
                    canCreateWorkspace={canCreate}
                />
                <section
                    className="dashboard-account-bar"
                    aria-label="تنظیمات فضای حساب و اشتراک"
                    data-dashboard-reveal
                >
                    <div className="dashboard-account-switcher">
                        <div className="dashboard-account-icon">
                            <Building2 aria-hidden="true" className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="dashboard-account-label">
                                حساب انتخاب‌شده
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
                                وضعیت اشتراک فعال
                            </p>
                            <p className="mt-1 truncate text-sm font-bold text-foreground">
                                {subscription
                                    ? 'پلن ' +
                                      subscription.plan.name +
                                      ' · وضعیت ' +
                                      subscription.status
                                    : 'اطلاعات اشتراک در دسترس نیست'}
                            </p>
                        </div>
                        <Link href="/plans" className="dashboard-plan-link">
                            پلن‌ها{' '}
                            <ArrowLeft aria-hidden="true" className="size-4" />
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
                            title="هنوز فضای کاری فعالی ندارید"
                            description={
                                archivedWorkspaces.length > 0
                                    ? 'فضاهای بایگانی‌شده در بخش جداگانه بایگانی در دسترس هستند و در صورت داشتن مجوز می‌توانید آن‌ها را بازیابی کنید.'
                                    : canCreate
                                      ? 'برای شروع، اولین فضای کسب‌وکار خود را بسازید. اطلاعات سازمان و شعب بعداً از بخش تنظیمات قابل مدیریت هستند.'
                                      : 'برای آشنایی با امکان ایجاد فضای کسب‌وکار، پلن‌های موجود را بررسی کنید.'
                            }
                            actionHref={
                                canCreate ? '/workspaces/business' : '/plans'
                            }
                            actionLabel={
                                canCreate
                                    ? 'ایجاد اولین کسب‌وکار'
                                    : 'مشاهده پلن‌ها'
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
                                    WORKSPACE OVERVIEW
                                </span>
                                <h2
                                    id="workspaces-heading"
                                    className="mt-2 text-2xl font-black tracking-tight"
                                >
                                    فضاهای کاری شما
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    فضای موردنظرت را انتخاب کن تا به ابزارها و
                                    بخش‌های مجاز همان فضا دسترسی پیدا کنی.
                                </p>
                            </div>
                            <p
                                className="dashboard-results-count"
                                aria-live="polite"
                            >
                                نمایش{' '}
                                <strong>
                                    {visibleWorkspaceCount.toLocaleString(
                                        'fa-IR',
                                    )}
                                </strong>{' '}
                                فضا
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
                                        dir="rtl"
                                        value={workspaceSearch}
                                        onChange={(event) =>
                                            setWorkspaceSearch(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="جست‌وجو در نام فضا، سازمان یا مالک"
                                        aria-label="جست‌وجوی فضای کاری"
                                    />
                                </label>
                                <label className="dashboard-sort-field">
                                    <span>مرتب‌سازی</span>
                                    <select
                                        aria-label="مرتب‌سازی فضاهای کاری"
                                        value={workspaceSort}
                                        onChange={(event) =>
                                            setWorkspaceSort(
                                                event.target.value as
                                                    | 'name'
                                                    | 'branches',
                                            )
                                        }
                                    >
                                        <option value="name">نام فضا</option>
                                        <option value="branches">
                                            تعداد شعب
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
                                        پاک‌کردن فیلترها
                                    </Button>
                                )}
                            </div>

                            <div
                                className="dashboard-filter-list"
                                role="group"
                                aria-label="فیلتر خانواده‌های فضای کاری"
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
                                            {option.count.toLocaleString(
                                                'fa-IR',
                                            )}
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
                                    <h3>فضایی با این مشخصات پیدا نشد</h3>
                                    <p>
                                        عبارت جست‌وجو یا نوع فضای انتخاب‌شده را
                                        تغییر بده تا نتایج بیشتری ببینی.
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
                                    نمایش همه فضاها
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-8">
                                {visibleGroups.personal && (
                                    <WorkspaceGroup
                                        kind="personal"
                                        title="فضای شخصی"
                                        description="ورودی ثابت و رایگان امور شخصی شما؛ مستقل از پلن و Tenant انتخاب‌شده."
                                        workspaces={filteredPersonal}
                                    />
                                )}
                                {visibleGroups.commercial && (
                                    <WorkspaceGroup
                                        kind="commercial"
                                        title="فضاهای تجاری"
                                        description="فروشگاه، رستوران، کافه، گیم‌نت، هتل و اقامتگاه."
                                        workspaces={familyWorkspaces.commercial}
                                    />
                                )}
                                {visibleGroups.industrial && (
                                    <WorkspaceGroup
                                        kind="industrial"
                                        title="فضاهای صنعتی"
                                        description="کارخانه، کارگاه تولیدی، واحد تولید و مونتاژ."
                                        workspaces={familyWorkspaces.industrial}
                                    />
                                )}
                                {visibleGroups.contracting && (
                                    <WorkspaceGroup
                                        kind="contracting"
                                        title="فضاهای پیمانکاری"
                                        description="پیمانکار مستقل، شرکت پیمانکاری و مجموعه‌های پروژه‌محور."
                                        workspaces={
                                            familyWorkspaces.contracting
                                        }
                                    />
                                )}
                                {visibleGroups.shared && (
                                    <WorkspaceGroup
                                        kind="shared"
                                        title="فضاهای مشارکتی"
                                        description="فضاهایی که در آن‌ها عضو هستید اما مالک Workspace نیستید؛ نقش و مالک در هر کارت مشخص است."
                                        workspaces={filteredSharedBusiness}
                                    />
                                )}
                            </div>
                        )}
                    </section>
                )}

                {archivedWorkspaces.length > 0 && (
                    <WorkspaceGroup
                        kind="archived"
                        title="بایگانی فضاهای کاری"
                        description={
                            'این فضاها از فهرست فعال خارج شده‌اند. فقط مالک هر فضای کاری امکان بازیابی آن را دارد.'
                        }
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
                        <h2>هر فضا، محدوده و دسترسی مشخص خودش را دارد.</h2>
                        <p>
                            مسیرهای مالی، عملیاتی و مدیریتی هر فضای کاری بر اساس
                            دسترسی‌هایی نمایش داده می‌شوند که سرور برای همان فضا
                            تعیین کرده است. تغییر فضای حساب و فضای کاری نیز از
                            مسیرهای فعلی سیستم انجام می‌شود.
                        </p>
                    </div>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'خانه Lenya' }],
};
