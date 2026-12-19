import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    Bell,
    Bot,
    CirclePlay,
    BookOpen,
    Check,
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
    Search,
    ShieldCheck,
    Target,
    Users,
    UserRound,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';

import '../../css/app-navigation.css';
import '../../css/app-workspace-sidebar.css';

type Props = {
    collapsed: boolean;
    onToggleCollapsed: () => void;
    onOpenCommandCenter: () => void;
};

const PLATFORM_ADMIN_LINKS = [
    { href: '/admin', title: 'نمای کلی مدیریت', icon: LayoutDashboard },
    { href: '/admin/growth', title: 'مرکز رشد و بازاریابی', icon: Activity },
    {
        href: '/admin/growth/missions',
        title: 'مأموریت‌ها و پاداش‌ها',
        icon: Target,
    },
    {
        href: '/admin/growth/missions/users',
        title: 'کاربران و کیف امتیاز',
        icon: Users,
    },
    { href: '/admin/growth/articles', title: 'انتشار مقاله', icon: BookOpen },
    {
        href: '/admin/growth/announcements',
        title: 'مدیریت اعلانات',
        icon: Megaphone,
    },
    {
        href: '/admin/growth/content',
        title: 'محتوای صفحات سایت',
        icon: FileText,
    },
    { href: '/admin/growth/media', title: 'کتابخانه رسانه', icon: Image },
    { href: '/admin/growth/plans', title: 'پلن‌ها و اشتراک‌ها', icon: Layers3 },
    { href: '/admin/growth/leads', title: 'سرنخ‌های فروش', icon: Users },
    { href: '/admin/growth/campaigns', title: 'کمپین‌ها', icon: TrendingUp },
    {
        href: '/admin/growth/experiments',
        title: 'آزمایش‌ها',
        icon: FlaskConical,
    },
    {
        href: '/admin/growth/demos',
        title: 'سناریوهای نمایشی',
        icon: CirclePlay,
    },
    { href: '/admin/growth/agent', title: 'دستیار بازاریابی', icon: Bot },
    {
        href: '/admin/growth/industries',
        title: 'صنایع و دسته‌ها',
        icon: Building2,
    },
] as const;

export function AppWorkspaceNavigation({
    collapsed,
    onToggleCollapsed,
    onOpenCommandCenter,
}: Props) {
    const { currentUrl } = useCurrentUrl();
    const { tenancy, announcements, growth, workspaceBrand } = usePage<{
        tenancy?: Tenancy | null;
        announcements: { unreadCount: number };
        growth: { isPlatformAdmin: boolean };
        workspaceBrand?: {
            displayName: string;
            logoUrl: string | null;
            lightLogoUrl: string | null;
            darkLogoUrl: string | null;
            symbolLogoUrl: string | null;
            slogan: string | null;
        } | null;
    }>().props;
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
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
        () => buildShortcutGroups(activeWorkspace, canCreateWorkspace),
        [activeWorkspace, canCreateWorkspace],
    );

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
            <div className="lenya-workspace-sidebar-brand">
                <div className="lenya-workspace-brand-lockup">
                    <span
                        className="lenya-workspace-brand-mark"
                        aria-hidden="true"
                    >
                        <Layers3 />
                    </span>
                    {!collapsed && (
                        <span className="lenya-workspace-brand-copy">
                            <strong>LENYA</strong>
                            <small>WORKSPACE OS</small>
                        </span>
                    )}
                </div>
                <button
                    type="button"
                    className="lenya-workspace-sidebar-toggle"
                    onClick={onToggleCollapsed}
                    aria-label={collapsed ? 'بازکردن ناوبری' : 'جمع‌کردن ناوبری'}
                    aria-expanded={!collapsed}
                    title={collapsed ? 'بازکردن ناوبری' : 'جمع‌کردن ناوبری'}
                >
                    {collapsed ? (
                        <PanelRightOpen aria-hidden="true" />
                    ) : (
                        <PanelRightClose aria-hidden="true" />
                    )}
                </button>
            </div>

            <div className="lenya-workspace-context">
                <span className="lenya-workspace-context-mark" aria-hidden="true">
                    {workspaceBrand?.logoUrl
                    || workspaceBrand?.lightLogoUrl
                    || workspaceBrand?.darkLogoUrl
                    || workspaceBrand?.symbolLogoUrl ? (
                        <>
                            <img
                                src={collapsed
                                    ? (workspaceBrand.symbolLogoUrl ?? workspaceBrand.darkLogoUrl ?? workspaceBrand.lightLogoUrl ?? workspaceBrand.logoUrl ?? '')
                                    : (workspaceBrand.darkLogoUrl ?? workspaceBrand.logoUrl ?? workspaceBrand.lightLogoUrl ?? '')}
                                alt=""
                                className="block size-full rounded-lg object-contain dark:hidden"
                            />
                            <img
                                src={collapsed
                                    ? (workspaceBrand.symbolLogoUrl ?? workspaceBrand.lightLogoUrl ?? workspaceBrand.darkLogoUrl ?? workspaceBrand.logoUrl ?? '')
                                    : (workspaceBrand.lightLogoUrl ?? workspaceBrand.logoUrl ?? workspaceBrand.darkLogoUrl ?? '')}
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
                                ? 'سطح دسترسی'
                                : 'فضای فعال'}
                        </small>
                        <strong title={workspaceBrand?.displayName ?? activeWorkspace?.name ?? 'مرکز مدیریت'}>
                            {growth.isPlatformAdmin && !activeWorkspace
                                ? 'مدیر کل پلتفرم'
                                : (workspaceBrand?.displayName ?? activeWorkspace?.name ?? 'مرکز مدیریت')}
                        </strong>
                        {workspaceBrand?.slogan && (
                            <small className="truncate">{workspaceBrand.slogan}</small>
                        )}
                    </span>
                )}
                {!collapsed && (
                    <span
                        className="lenya-workspace-context-state"
                        role="img"
                        aria-label="فضای کاری انتخاب‌شده"
                    >
                        <span />
                    </span>
                )}
            </div>

            {!collapsed && activeWorkspace?.type === 'business' && (
                <div className="flex flex-col gap-2 px-3 pt-2">
                    <Link
                        href={`/workspaces/${activeWorkspace.id}/industry-pack`}
                        className="text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >
                        مدیریت بسته صنفی
                    </Link>
                    <Link
                        href={`/workspaces/${activeWorkspace.id}/branding`}
                        className="text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >
                        مدیریت هویت برند
                    </Link>
                </div>
            )}

            <div className="lenya-workspace-nav-overview">
                <button
                    type="button"
                    className="lenya-workspace-command-trigger"
                    onClick={onOpenCommandCenter}
                    aria-label={collapsed ? 'جست‌وجو و فرمان‌ها' : undefined}
                    title="جست‌وجو و فرمان‌ها"
                >
                    <Search aria-hidden="true" />
                    {!collapsed && (
                        <>
                            <span>جست‌وجو و فرمان‌ها</span>
                            <kbd>
                                <Command aria-hidden="true" /> K
                            </kbd>
                        </>
                    )}
                </button>
            </div>

            <nav
                className="lenya-workspace-sidebar-nav"
                aria-label="بخش‌های فضای کاری"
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
                    title={collapsed ? 'اعلانات' : undefined}
                >
                    <Bell
                        aria-hidden="true"
                        className="lenya-workspace-nav-item-icon"
                    />
                    {!collapsed && (
                        <span className="lenya-workspace-nav-item-label">
                            اعلانات
                        </span>
                    )}
                    {announcements.unreadCount > 0 && (
                        <span
                            className="lenya-workspace-announcement-count"
                            aria-label={
                                announcements.unreadCount + ' اعلان خوانده‌نشده'
                            }
                        >
                            {announcements.unreadCount > 99
                                ? '۹۹+'
                                : announcements.unreadCount.toLocaleString(
                                      'fa-IR',
                                  )}
                        </span>
                    )}
                </Link>

                {availableWorkspaces.length > 0 && (
                    <section
                        className="lenya-workspace-access-section"
                        aria-label="فضاهای کاری در دسترس"
                    >
                        {!collapsed && (
                            <div className="lenya-workspace-access-heading">
                                <strong>فضاهای کاری من</strong>
                                <span>
                                    {availableWorkspaces.length.toLocaleString(
                                        'fa-IR',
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
                                const accessibleName =
                                    workspace.name +
                                    ' · ' +
                                    workspace.tenantName;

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
                                        aria-current={
                                            selected ? 'page' : undefined
                                        }
                                        aria-pressed={selected}
                                        aria-label={accessibleName}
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
                                                    {workspace.tenantName}
                                                    {' · '}
                                                    {workspace.type ===
                                                    'business'
                                                        ? 'کسب‌وکار'
                                                        : 'شخصی'}
                                                </small>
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
                        aria-label="مدیریت پلتفرم"
                    >
                        <div className="lenya-workspace-admin-nav-heading">
                            <ShieldCheck aria-hidden="true" />
                            {!collapsed && <span>پنل مدیریت لنیا</span>}
                        </div>
                        <div className="lenya-workspace-admin-nav-items">
                            {PLATFORM_ADMIN_LINKS.map((item) => {
                                const Icon = item.icon;
                                const active = activeAdminHref === item.href;

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        title={
                                            collapsed ? item.title : undefined
                                        }
                                        className={
                                            'lenya-workspace-admin-nav-item' +
                                            (active ? ' is-active' : '')
                                        }
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="lenya-workspace-nav-item-icon"
                                        />
                                        {!collapsed && (
                                            <span>{item.title}</span>
                                        )}
                                        {!collapsed && active && (
                                            <span className="lenya-workspace-admin-current">
                                                فعال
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
                                onClick={() => toggleGroup(group.id)}
                                aria-expanded={expanded}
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
                                {!collapsed && (
                                    <span className="lenya-workspace-nav-group-label">
                                        <strong>{group.title}</strong>
                                    </span>
                                )}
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
                                aria-hidden={!expanded}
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
                                                    tabIndex={expanded ? 0 : -1}
                                                    title={item.title}
                                                >
                                                    <Icon
                                                        aria-hidden="true"
                                                        className="lenya-workspace-nav-item-icon"
                                                    />
                                                    {!collapsed && (
                                                        <span>
                                                            {item.title}
                                                        </span>
                                                    )}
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
                                                tabIndex={expanded ? 0 : -1}
                                                title={
                                                    collapsed
                                                        ? item.title
                                                        : undefined
                                                }
                                                className={
                                                    'lenya-workspace-nav-item' +
                                                    (active ? ' is-active' : '')
                                                }
                                            >
                                                <Icon
                                                    aria-hidden="true"
                                                    className="lenya-workspace-nav-item-icon"
                                                />
                                                {!collapsed && (
                                                    <span className="lenya-workspace-nav-item-label">
                                                        {item.title}
                                                    </span>
                                                )}
                                                {!collapsed && active && (
                                                    <span className="lenya-workspace-nav-item-current">
                                                        اینجا هستید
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
                            <strong>شعب فعال</strong>
                            <small>
                                {activeWorkspace
                                    ? activeWorkspace.active_branches_count.toLocaleString(
                                          'fa-IR',
                                      )
                                    : 'فضای مدیریتی'}
                            </small>
                        </span>
                    )}
                </div>
                {!collapsed && (
                    <span className="lenya-workspace-footer-caption">
                        محیط یکپارچه مدیریت لنیا
                    </span>
                )}
            </footer>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                workspace={activeWorkspace}
            />
        </>
    );
}
