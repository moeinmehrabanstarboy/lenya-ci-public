import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    Bell,
    Bot,
    CirclePlay,
    BookOpen,
    Check,
    Clock3,
    Building2,
    TrendingUp,
    ChevronDown,
    Command,
    FileText,
    FlaskConical,
    GitBranch,
    Image,
    Layers3,
    LayoutDashboard,
    Megaphone,
    PanelRightClose,
    PanelRightOpen,
    Palette,
    Pin,
    Search,
    ShieldCheck,
    Target,
    Users,
    UserRound,
} from 'lucide-react';
import { useEffect, useId, useMemo, useState, type MouseEvent } from 'react';

import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';
import { normalizeLocale, translate } from '@/lib/locale';
import {
    DEFAULT_NAVIGATION_PREFERENCES,
    recordNavigationShortcutUse,
    type NavigationShortcutPreferences,
} from '@/lib/navigation-preferences';

import '../../css/app-navigation.css';
import '../../css/app-workspace-sidebar.css';
import '../../css/app-workspace-sidebar-glass.css';

type Props = {
    collapsed: boolean;
    onToggleCollapsed: () => void;
    onOpenCommandCenter: () => void;
};

const PLATFORM_ADMIN_LINKS = [
    {
        href: '/admin',
        title: 'navigation.adminOverview',
        icon: LayoutDashboard,
    },
    { href: '/admin/growth', title: 'navigation.adminGrowth', icon: Activity },
    {
        href: '/admin/growth/backgrounds',
        title: 'navigation.adminBackgrounds',
        icon: Palette,
    },
    {
        href: '/admin/growth/missions',
        title: 'navigation.adminMissions',
        icon: Target,
    },
    {
        href: '/admin/growth/missions/users',
        title: 'navigation.activeUsersAndPoints',
        icon: Users,
    },
    {
        href: '/admin/growth/articles',
        title: 'navigation.adminArticles',
        icon: BookOpen,
    },
    {
        href: '/admin/growth/announcements',
        title: 'navigation.manageAnnouncements',
        icon: Megaphone,
    },
    {
        href: '/admin/growth/content',
        title: 'navigation.adminContent',
        icon: FileText,
    },
    {
        href: '/admin/growth/media',
        title: 'navigation.adminMedia',
        icon: Image,
    },
    {
        href: '/admin/growth/plans',
        title: 'navigation.adminPlans',
        icon: Layers3,
    },
    {
        href: '/admin/growth/leads',
        title: 'navigation.adminLeads',
        icon: Users,
    },
    {
        href: '/admin/growth/campaigns',
        title: 'navigation.adminCampaigns',
        icon: TrendingUp,
    },
    {
        href: '/admin/growth/experiments',
        title: 'navigation.adminExperiments',
        icon: FlaskConical,
    },
    {
        href: '/admin/growth/demos',
        title: 'navigation.adminDemos',
        icon: CirclePlay,
    },
    {
        href: '/admin/growth/agent',
        title: 'navigation.adminMarketingAssistant',
        icon: Bot,
    },
    {
        href: '/admin/growth/industries',
        title: 'navigation.adminIndustries',
        icon: Building2,
    },
] as const;

export function AppWorkspaceNavigation({
    collapsed,
    onToggleCollapsed,
    onOpenCommandCenter,
}: Props) {
    const { currentUrl } = useCurrentUrl();
    const {
        tenancy,
        announcements,
        growth,
        locale: localePreference,
        workspaceBrand,
        uxPreferences,
    } = usePage<{
        tenancy?: Tenancy | null;
        announcements: { unreadCount: number };
        growth: { isPlatformAdmin: boolean };
        locale?: string;
        uxPreferences?: {
            navigation?: NavigationShortcutPreferences;
        };
        workspaceBrand?: {
            displayName: string;
            logoUrl: string | null;
            lightLogoUrl: string | null;
            darkLogoUrl: string | null;
            symbolLogoUrl: string | null;
            slogan: string | null;
        } | null;
    }>().props;
    const locale = normalizeLocale(localePreference);
    const sidebarToggleLabel =
        locale === 'fa'
            ? collapsed
                ? 'بازکردن سایدبار'
                : 'جمع‌کردن سایدبار'
            : collapsed
              ? 'Expand sidebar'
              : 'Collapse sidebar';
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const branchGuideDialogId = useId();
    const [switchingWorkspaceId, setSwitchingWorkspaceId] = useState<
        number | null
    >(null);
    const [openGroupId, setOpenGroupId] = useState<string | null>('core');

    const currentWorkspaceId = tenancy?.currentWorkspaceId;
    const currentTenantId = tenancy?.currentTenant?.id ?? null;
    const availableWorkspaces = tenancy?.availableWorkspaces ?? [];
    const activeWorkspace =
        tenancy?.workspaces?.find(
            (workspace) => workspace.id === currentWorkspaceId,
        ) ?? null;
    const canCreateWorkspace =
        tenancy?.subscription?.businessWorkspace.canCreate ?? false;
    const groups = useMemo(
        () => buildShortcutGroups(activeWorkspace, canCreateWorkspace, locale),
        [activeWorkspace, canCreateWorkspace, locale],
    );
    const navigationPreferences =
        uxPreferences?.navigation ?? DEFAULT_NAVIGATION_PREFERENCES;
    const availableShortcutItems = useMemo(
        () => groups.flatMap((group) => group.items),
        [groups],
    );
    const availableShortcutsByHref = useMemo(
        () =>
            new Map(
                availableShortcutItems.map(
                    (item) => [item.href, item] as const,
                ),
            ),
        [availableShortcutItems],
    );
    const pinnedShortcuts = navigationPreferences.pinned
        .map((href) => availableShortcutsByHref.get(href))
        .filter((item): item is ShortcutItem => item !== undefined);
    const pinnedHrefs = new Set(navigationPreferences.pinned);
    const recentShortcuts = navigationPreferences.recent
        .filter((href) => !pinnedHrefs.has(href))
        .map((href) => availableShortcutsByHref.get(href))
        .filter((item): item is ShortcutItem => item !== undefined)
        .filter((item) => !isActive(item.href))
        .slice(0, 3);

    const activeGroupId =
        groups.find((group) => group.items.some((item) => isActive(item.href)))
            ?.id ?? null;

    const activeAdminHref = growth.isPlatformAdmin
        ? ([...PLATFORM_ADMIN_LINKS]
              .filter(
                  (item) =>
                      currentUrl === item.href ||
                      currentUrl.startsWith(item.href + '/'),
              )
              .sort((left, right) => right.href.length - left.href.length)[0]
              ?.href ?? null)
        : null;

    useEffect(() => {
        setOpenGroupId(activeGroupId);
    }, [activeGroupId]);

    function isActive(href: string) {
        const targetPath = new URL(href, 'http://localhost').pathname;
        const sectionPath = targetPath.endsWith('/')
            ? targetPath
            : targetPath + '/';

        return currentUrl === targetPath || currentUrl.startsWith(sectionPath);
    }

    function needsBranchSetup(item: ShortcutItem) {
        return (
            item.requiresActiveBranch &&
            activeWorkspace !== null &&
            activeWorkspace.active_branches_count === 0
        );
    }

    function handleShortcutNavigation(
        event: MouseEvent<Element>,
        item: ShortcutItem,
    ) {
        if (needsBranchSetup(item)) {
            event.preventDefault();
            setBranchGuideOpen(true);
        }
    }

    function handlePinnedShortcutClick(
        event: MouseEvent<Element>,
        item: ShortcutItem,
    ) {
        if (needsBranchSetup(item)) {
            event.preventDefault();
            setBranchGuideOpen(true);
            return;
        }

        recordNavigationShortcutUse(item.href);
    }

    function handleGroupTriggerClick(group: (typeof groups)[number]) {
        if (!collapsed) {
            toggleGroup(group.id);
            return;
        }

        const destination =
            group.items.find((item) => isActive(item.href)) ??
            group.items.find((item) => !needsBranchSetup(item)) ??
            group.items[0];

        if (!destination) {
            return;
        }

        if (needsBranchSetup(destination)) {
            setBranchGuideOpen(true);
            return;
        }

        router.visit(destination.href);
    }

    function toggleGroup(groupId: string) {
        setOpenGroupId((current) => (current === groupId ? null : groupId));
    }

    function switchWorkspace(workspaceId: number) {
        const target = availableWorkspaces.find(
            (workspace) => workspace.id === workspaceId,
        );
        if (
            !target ||
            (target.id === currentWorkspaceId &&
                target.tenantId === currentTenantId) ||
            switchingWorkspaceId !== null
        ) {
            return;
        }

        setSwitchingWorkspaceId(workspaceId);
        router.post(
            '/workspace/switch',
            { workspace_id: workspaceId },
            {
                preserveScroll: true,
                onFinish: () => setSwitchingWorkspaceId(null),
            },
        );
    }

    return (
        <>
            <svg
                aria-hidden="true"
                className="lenya-glass-filter-defs"
                width="0"
                height="0"
                focusable="false"
            >
                <defs>
                    <filter
                        id="lenya-glass-distortion"
                        x="0%"
                        y="0%"
                        width="100%"
                        height="100%"
                    >
                        <feTurbulence
                            type="fractalNoise"
                            baseFrequency="0.012 0.012"
                            numOctaves="1"
                            seed="92"
                            result="noise"
                        />
                        <feGaussianBlur
                            in="noise"
                            stdDeviation="1.25"
                            result="blurred"
                        />
                        <feDisplacementMap
                            in="SourceGraphic"
                            in2="blurred"
                            scale="28"
                            xChannelSelector="R"
                            yChannelSelector="G"
                        />
                    </filter>
                </defs>
            </svg>
            <div className="lenya-workspace-sidebar-brand">
                <button
                    type="button"
                    className="lenya-workspace-sidebar-toggle"
                    onClick={onToggleCollapsed}
                    aria-label={sidebarToggleLabel}
                    aria-expanded={!collapsed}
                    data-collapsed={collapsed ? 'true' : 'false'}
                    title={sidebarToggleLabel}
                >
                    {collapsed ? (
                        <PanelRightOpen aria-hidden="true" />
                    ) : (
                        <PanelRightClose aria-hidden="true" />
                    )}
                    <span className="lenya-workspace-sidebar-toggle-label">
                        {sidebarToggleLabel}
                    </span>
                </button>
            </div>

            <div className="lenya-workspace-context">
                <span
                    className="lenya-workspace-context-mark"
                    aria-hidden="true"
                >
                    {workspaceBrand?.logoUrl ||
                    workspaceBrand?.lightLogoUrl ||
                    workspaceBrand?.darkLogoUrl ||
                    workspaceBrand?.symbolLogoUrl ? (
                        <>
                            <img
                                src={
                                    collapsed
                                        ? (workspaceBrand.symbolLogoUrl ??
                                          workspaceBrand.darkLogoUrl ??
                                          workspaceBrand.lightLogoUrl ??
                                          workspaceBrand.logoUrl ??
                                          '')
                                        : (workspaceBrand.darkLogoUrl ??
                                          workspaceBrand.logoUrl ??
                                          workspaceBrand.lightLogoUrl ??
                                          '')
                                }
                                alt=""
                                className="block size-full rounded-lg object-contain dark:hidden"
                            />
                            <img
                                src={
                                    collapsed
                                        ? (workspaceBrand.symbolLogoUrl ??
                                          workspaceBrand.lightLogoUrl ??
                                          workspaceBrand.darkLogoUrl ??
                                          workspaceBrand.logoUrl ??
                                          '')
                                        : (workspaceBrand.lightLogoUrl ??
                                          workspaceBrand.logoUrl ??
                                          workspaceBrand.darkLogoUrl ??
                                          '')
                                }
                                alt=""
                                className="hidden size-full rounded-lg object-contain dark:block"
                            />
                        </>
                    ) : (
                        <Building2 />
                    )}
                </span>
                {!collapsed && (
                    <span className="lenya-workspace-context-copy">
                        <small>
                            {growth.isPlatformAdmin
                                ? translate(
                                      locale,
                                      'navigation.platformManagement',
                                  )
                                : translate(
                                      locale,
                                      'navigation.activeWorkspace',
                                  )}
                        </small>
                        <strong
                            title={
                                workspaceBrand?.displayName ??
                                activeWorkspace?.name ??
                                translate(locale, 'navigation.adminPanel')
                            }
                        >
                            {growth.isPlatformAdmin && !activeWorkspace
                                ? translate(
                                      locale,
                                      'navigation.platformManagement',
                                  )
                                : (workspaceBrand?.displayName ??
                                  activeWorkspace?.name ??
                                  translate(locale, 'navigation.adminPanel'))}
                        </strong>
                        {workspaceBrand?.slogan && (
                            <small className="truncate">
                                {workspaceBrand.slogan}
                            </small>
                        )}
                    </span>
                )}
                {!collapsed && (
                    <span
                        className="lenya-workspace-context-state"
                        role="img"
                        aria-label={translate(
                            locale,
                            'navigation.selectedWorkspace',
                        )}
                    >
                        <span />
                    </span>
                )}
            </div>

            <div className="lenya-workspace-nav-overview">
                <button
                    type="button"
                    className="lenya-workspace-command-trigger"
                    onClick={onOpenCommandCenter}
                    aria-label={
                        collapsed
                            ? translate(locale, 'navigation.commandSearch')
                            : undefined
                    }
                    title={translate(locale, 'navigation.commandSearch')}
                >
                    <Search aria-hidden="true" />
                    {!collapsed && (
                        <>
                            <span>
                                {translate(locale, 'navigation.commandSearch')}
                            </span>
                            <kbd>
                                <Command aria-hidden="true" /> K
                            </kbd>
                        </>
                    )}
                </button>
            </div>

            <nav
                className="lenya-workspace-sidebar-nav"
                aria-label={translate(locale, 'navigation.sections')}
            >
                <Link
                    href="/announcements"
                    aria-current={
                        isActive('/announcements') ? 'page' : undefined
                    }
                    className={
                        'lenya-workspace-nav-item lenya-workspace-announcement-link' +
                        (isActive('/announcements') ? ' is-active' : '')
                    }
                    title={
                        collapsed
                            ? translate(locale, 'navigation.announcements')
                            : undefined
                    }
                >
                    <Bell
                        aria-hidden="true"
                        className="lenya-workspace-nav-item-icon"
                    />
                    {!collapsed && (
                        <span className="lenya-workspace-nav-item-label">
                            {translate(locale, 'navigation.announcements')}
                        </span>
                    )}
                    {announcements.unreadCount > 0 && (
                        <span
                            className="lenya-workspace-announcement-count"
                            aria-label={translate(
                                locale,
                                'navigation.unreadAnnouncements',
                                {
                                    count: announcements.unreadCount.toLocaleString(
                                        locale,
                                    ),
                                },
                            )}
                        >
                            {announcements.unreadCount > 99
                                ? '99+'
                                : announcements.unreadCount.toLocaleString(
                                      locale,
                                  )}
                        </span>
                    )}
                </Link>

                {pinnedShortcuts.length > 0 ? (
                    <section
                        className="lenya-workspace-pinned-section"
                        aria-label={translate(
                            locale,
                            'navigation.pinnedShortcuts',
                        )}
                    >
                        {!collapsed ? (
                            <div className="lenya-workspace-pinned-heading">
                                <strong>
                                    <Pin aria-hidden="true" />
                                    {translate(
                                        locale,
                                        'navigation.pinnedShortcuts',
                                    )}
                                </strong>
                                <span>
                                    {pinnedShortcuts.length.toLocaleString(
                                        locale,
                                    )}
                                </span>
                            </div>
                        ) : null}
                        <div className="lenya-workspace-pinned-items">
                            {pinnedShortcuts.map((item) => {
                                const Icon = item.icon;
                                const active = isActive(item.href);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        aria-label={item.title}
                                        title={
                                            collapsed ? item.title : undefined
                                        }
                                        className={
                                            'lenya-workspace-nav-item lenya-workspace-pinned-item' +
                                            (item.featured
                                                ? ' is-featured'
                                                : '') +
                                            (active ? ' is-active' : '')
                                        }
                                        onClick={(event) =>
                                            handlePinnedShortcutClick(
                                                event,
                                                item,
                                            )
                                        }
                                        aria-haspopup={
                                            needsBranchSetup(item)
                                                ? 'dialog'
                                                : undefined
                                        }
                                        aria-expanded={
                                            needsBranchSetup(item)
                                                ? branchGuideOpen
                                                : undefined
                                        }
                                        aria-controls={
                                            needsBranchSetup(item)
                                                ? branchGuideDialogId
                                                : undefined
                                        }
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="lenya-workspace-nav-item-icon"
                                        />
                                        {!collapsed ? (
                                            <span className="lenya-workspace-nav-item-label">
                                                {item.title}
                                            </span>
                                        ) : null}
                                        {!collapsed && active ? (
                                            <span className="lenya-workspace-nav-item-current">
                                                {translate(
                                                    locale,
                                                    'navigation.currentLocation',
                                                )}
                                            </span>
                                        ) : null}
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                ) : null}

                {recentShortcuts.length > 0 ? (
                    <section
                        className="lenya-workspace-pinned-section lenya-workspace-recent-section"
                        aria-label={translate(
                            locale,
                            'navigation.recentShortcuts',
                        )}
                    >
                        {!collapsed ? (
                            <div className="lenya-workspace-pinned-heading">
                                <strong>
                                    <Clock3 aria-hidden="true" />
                                    {translate(
                                        locale,
                                        'navigation.recentShortcuts',
                                    )}
                                </strong>
                                <span>
                                    {recentShortcuts.length.toLocaleString(
                                        locale,
                                    )}
                                </span>
                            </div>
                        ) : null}
                        <div className="lenya-workspace-pinned-items">
                            {recentShortcuts.map((item, index) => {
                                const Icon = item.icon;
                                const active = isActive(item.href);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        aria-label={item.title}
                                        title={
                                            collapsed ? item.title : undefined
                                        }
                                        className={
                                            'lenya-workspace-nav-item lenya-workspace-pinned-item lenya-workspace-recent-item' +
                                            (item.featured
                                                ? ' is-featured'
                                                : '') +
                                            (active ? ' is-active' : '')
                                        }
                                        onClick={(event) =>
                                            handleShortcutNavigation(
                                                event,
                                                item,
                                            )
                                        }
                                        aria-haspopup={
                                            needsBranchSetup(item)
                                                ? 'dialog'
                                                : undefined
                                        }
                                        aria-expanded={
                                            needsBranchSetup(item)
                                                ? branchGuideOpen
                                                : undefined
                                        }
                                        aria-controls={
                                            needsBranchSetup(item)
                                                ? branchGuideDialogId
                                                : undefined
                                        }
                                    >
                                        <span
                                            className="lenya-workspace-recent-rank"
                                            aria-hidden="true"
                                        >
                                            {String(index + 1).padStart(2, '0')}
                                        </span>
                                        <Icon
                                            aria-hidden="true"
                                            className="lenya-workspace-nav-item-icon"
                                        />
                                        {!collapsed ? (
                                            <span className="lenya-workspace-nav-item-label">
                                                {item.title}
                                            </span>
                                        ) : null}
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                ) : null}

                {availableWorkspaces.length > 0 && (
                    <section
                        className="lenya-workspace-access-section"
                        aria-label={translate(
                            locale,
                            'navigation.availableWorkspaces',
                        )}
                    >
                        {!collapsed && (
                            <div className="lenya-workspace-access-heading">
                                <strong>
                                    {translate(
                                        locale,
                                        'navigation.myWorkspaces',
                                    )}
                                </strong>
                                <span>
                                    {availableWorkspaces.length.toLocaleString(
                                        locale,
                                    )}
                                </span>
                            </div>
                        )}
                        <div className="lenya-workspace-access-items">
                            {availableWorkspaces.map((workspace) => {
                                const selected =
                                    workspace.id === currentWorkspaceId &&
                                    workspace.tenantId === currentTenantId;
                                const switching =
                                    switchingWorkspaceId === workspace.id;
                                const WorkspaceIcon =
                                    workspace.type === 'business'
                                        ? Building2
                                        : UserRound;
                                const workspaceTypeLabel = translate(
                                    locale,
                                    workspace.type === 'business'
                                        ? 'workspace.business'
                                        : 'workspace.personal',
                                );
                                const workspaceTenantName =
                                    workspace.tenantName ||
                                    tenancy?.tenants?.find(
                                        (tenant) =>
                                            tenant.id === workspace.tenantId,
                                    )?.name ||
                                    '';
                                const accessibleName = [
                                    workspace.name,
                                    workspaceTenantName,
                                    workspaceTypeLabel,
                                ]
                                    .filter(Boolean)
                                    .join(' · ');

                                return (
                                    <button
                                        key={
                                            workspace.tenantId +
                                            ':' +
                                            workspace.id
                                        }
                                        type="button"
                                        className="lenya-workspace-access-item"
                                        data-active={selected}
                                        aria-busy={switching}
                                        aria-current={
                                            selected ? 'page' : undefined
                                        }
                                        aria-pressed={selected}
                                        title={
                                            collapsed
                                                ? accessibleName
                                                : undefined
                                        }
                                        disabled={
                                            selected ||
                                            switchingWorkspaceId !== null
                                        }
                                        onClick={() =>
                                            switchWorkspace(workspace.id)
                                        }
                                    >
                                        <span className="lenya-workspace-access-icon">
                                            <WorkspaceIcon aria-hidden="true" />
                                        </span>
                                        {!collapsed && (
                                            <span className="lenya-workspace-access-copy">
                                                <strong>
                                                    {workspace.name}
                                                </strong>
                                                <small>
                                                    {workspaceTenantName
                                                        ? `${workspaceTenantName} · `
                                                        : ''}
                                                    {workspaceTypeLabel}
                                                </small>
                                            </span>
                                        )}
                                        {collapsed && (
                                            <span className="sr-only">
                                                {accessibleName}
                                            </span>
                                        )}
                                        {!collapsed && selected && (
                                            <Check
                                                aria-hidden="true"
                                                className="lenya-workspace-access-current"
                                            />
                                        )}
                                        {!collapsed && switching && (
                                            <span
                                                className="lenya-workspace-access-spinner"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </section>
                )}

                {growth.isPlatformAdmin && (
                    <section
                        className="lenya-workspace-admin-nav"
                        aria-label={translate(
                            locale,
                            'navigation.platformManagement',
                        )}
                    >
                        <div className="lenya-workspace-admin-nav-heading">
                            <ShieldCheck aria-hidden="true" />
                            {!collapsed && (
                                <span>
                                    {translate(locale, 'navigation.adminPanel')}
                                </span>
                            )}
                        </div>
                        <div className="lenya-workspace-admin-nav-items">
                            {PLATFORM_ADMIN_LINKS.map((item) => {
                                const Icon = item.icon;
                                const title = translate(locale, item.title);
                                const active = activeAdminHref === item.href;

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        title={collapsed ? title : undefined}
                                        className={
                                            'lenya-workspace-admin-nav-item' +
                                            (active ? ' is-active' : '')
                                        }
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="lenya-workspace-nav-item-icon"
                                        />
                                        {!collapsed && <span>{title}</span>}
                                        {!collapsed && active && (
                                            <span className="lenya-workspace-admin-current">
                                                {translate(
                                                    locale,
                                                    'navigation.current',
                                                )}
                                            </span>
                                        )}
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                )}

                {groups.map((group) => {
                    const activeGroup = group.id === activeGroupId;
                    const GroupIcon = group.items[0]?.icon;
                    const expanded = openGroupId === group.id;
                    const panelId = 'lenya-workspace-group-' + group.id;

                    return (
                        <section
                            key={group.id}
                            className={
                                'lenya-workspace-nav-group' +
                                (activeGroup ? ' is-current' : '')
                            }
                        >
                            <button
                                type="button"
                                className="lenya-workspace-nav-group-trigger"
                                onClick={() => handleGroupTriggerClick(group)}
                                aria-label={collapsed ? group.title : undefined}
                                aria-expanded={!collapsed && expanded}
                                aria-controls={panelId}
                                aria-current={
                                    activeGroup ? 'location' : undefined
                                }
                                data-active={activeGroup}
                                title={collapsed ? group.title : undefined}
                            >
                                {GroupIcon && (
                                    <span className="lenya-workspace-nav-group-icon">
                                        <GroupIcon aria-hidden="true" />
                                    </span>
                                )}
                                <span
                                    className="lenya-workspace-nav-group-label"
                                    aria-hidden={collapsed}
                                >
                                    <strong>{group.title}</strong>
                                </span>
                                {!collapsed && (
                                    <ChevronDown
                                        aria-hidden="true"
                                        className="lenya-workspace-nav-group-chevron"
                                    />
                                )}
                            </button>

                            <div
                                id={panelId}
                                className="lenya-workspace-nav-panel"
                                data-expanded={expanded}
                                aria-hidden={collapsed || !expanded}
                            >
                                <div className="lenya-workspace-nav-items">
                                    {group.items.map((item) => {
                                        const Icon = item.icon;
                                        const active = isActive(item.href);

                                        if (needsBranchSetup(item)) {
                                            return (
                                                <button
                                                    key={item.href}
                                                    type="button"
                                                    className="lenya-workspace-nav-item"
                                                    onClick={() =>
                                                        setBranchGuideOpen(true)
                                                    }
                                                    aria-label={item.title}
                                                    aria-haspopup="dialog"
                                                    aria-expanded={
                                                        branchGuideOpen
                                                    }
                                                    aria-controls={
                                                        branchGuideDialogId
                                                    }
                                                    tabIndex={!collapsed && expanded ? 0 : -1}
                                                    title={item.title}
                                                >
                                                    <Icon
                                                        aria-hidden="true"
                                                        className="lenya-workspace-nav-item-icon"
                                                    />
                                                    <span
                                                        className="lenya-workspace-nav-item-label"
                                                        aria-hidden={collapsed}
                                                    >
                                                        {item.title}
                                                    </span>
                                                </button>
                                            );
                                        }

                                        return (
                                            <Link
                                                key={item.href}
                                                href={item.href}
                                                aria-current={
                                                    active ? 'page' : undefined
                                                }
                                                aria-label={item.title}
                                                tabIndex={!collapsed && expanded ? 0 : -1}
                                                title={
                                                    collapsed
                                                        ? item.title
                                                        : undefined
                                                }
                                                className={
                                                    'lenya-workspace-nav-item' +
                                                    (item.featured
                                                        ? ' is-featured'
                                                        : '') +
                                                    (active ? ' is-active' : '')
                                                }
                                            >
                                                <Icon
                                                    aria-hidden="true"
                                                    className="lenya-workspace-nav-item-icon"
                                                />
                                                <span
                                                    className="lenya-workspace-nav-item-label"
                                                    aria-hidden={collapsed}
                                                >
                                                    {item.title}
                                                </span>
                                                {!collapsed && active && (
                                                    <span className="lenya-workspace-nav-item-current">
                                                        {translate(
                                                            locale,
                                                            'navigation.currentLocation',
                                                        )}
                                                    </span>
                                                )}
                                            </Link>
                                        );
                                    })}
                                </div>
                            </div>
                        </section>
                    );
                })}
            </nav>

            <footer className="lenya-workspace-sidebar-footer">
                <div className="lenya-workspace-footer-status">
                    <span
                        className="lenya-workspace-footer-icon"
                        aria-hidden="true"
                    >
                        <GitBranch />
                    </span>
                    {!collapsed && (
                        <span className="lenya-workspace-footer-copy">
                            <strong>
                                {translate(locale, 'navigation.activeBranches')}
                            </strong>
                            <small>
                                {activeWorkspace
                                    ? activeWorkspace.active_branches_count.toLocaleString(
                                          locale,
                                      )
                                    : translate(
                                          locale,
                                          'navigation.managerWorkspace',
                                      )}
                            </small>
                        </span>
                    )}
                </div>
                {!collapsed && (
                    <span className="lenya-workspace-footer-caption">
                        {translate(locale, 'navigation.platformTagline')}
                    </span>
                )}
            </footer>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                dialogId={branchGuideDialogId}
                workspace={activeWorkspace}
            />
        </>
    );
}
