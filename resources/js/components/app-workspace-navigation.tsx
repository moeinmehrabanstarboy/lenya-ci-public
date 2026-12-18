import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    ChevronDown,
    Command,
    GitBranch,
    Layers3,
    PanelRightClose,
    PanelRightOpen,
    Search,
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

export function AppWorkspaceNavigation({
    collapsed,
    onToggleCollapsed,
    onOpenCommandCenter,
}: Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { tenancy } = usePage<{ tenancy: Tenancy }>().props;
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>({
        core: true,
    });

    const activeWorkspace =
        tenancy.workspaces.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ?? null;
    const canCreateWorkspace =
        tenancy.subscription?.businessWorkspace.canCreate ?? false;
    const groups = useMemo(
        () => buildShortcutGroups(activeWorkspace, canCreateWorkspace),
        [activeWorkspace, canCreateWorkspace],
    );

    const activeGroupId =
        groups.find((group) =>
            group.items.some((item) => isCurrentOrParentUrl(item.href)),
        )?.id ?? null;

    useEffect(() => {
        if (activeGroupId) {
            setOpenGroups((current) => ({
                ...current,
                [activeGroupId]: true,
            }));
        }
    }, [activeGroupId]);

    const totalDestinations = groups.reduce(
        (total, group) => total + group.items.length,
        0,
    );

    function isActive(href: string) {
        return isCurrentOrParentUrl(href);
    }

    function needsBranchSetup(item: ShortcutItem) {
        return (
            item.requiresActiveBranch &&
            activeWorkspace !== null &&
            activeWorkspace.active_branches_count === 0
        );
    }

    function toggleGroup(groupId: string) {
        setOpenGroups((current) => ({
            ...current,
            [groupId]: !(current[groupId] ?? groupId === 'core'),
        }));
    }

    return (
        <>
            <div className="lenya-workspace-sidebar-brand">
                <div className="lenya-workspace-brand-lockup">
                    <span className="lenya-workspace-brand-mark" aria-hidden="true">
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
                    <Building2 />
                </span>
                {!collapsed && (
                    <span className="lenya-workspace-context-copy">
                        <small>فضای فعال</small>
                        <strong title={activeWorkspace?.name ?? 'مرکز مدیریت'}>
                            {activeWorkspace?.name ?? 'مرکز مدیریت'}
                        </strong>
                    </span>
                )}
                {!collapsed && (
                    <span className="lenya-workspace-context-state" aria-label="فضای کاری انتخاب‌شده">
                        <span />
                    </span>
                )}
            </div>

            <div className="lenya-workspace-nav-overview">
                {!collapsed && (
                    <>
                        <span>ناوبری هوشمند</span>
                        <small>
                            {groups.length.toLocaleString('fa-IR')} مجموعه
                            <i aria-hidden="true">·</i>
                            {totalDestinations.toLocaleString('fa-IR')} مقصد
                        </small>
                    </>
                )}
                <button
                    type="button"
                    className="lenya-workspace-command-trigger"
                    onClick={onOpenCommandCenter}
                    aria-label="جست‌وجو و فرمان‌ها"
                    title="جست‌وجو و فرمان‌ها"
                >
                    <Search aria-hidden="true" />
                    {!collapsed && (
                        <>
                            <span>جست‌وجو و فرمان‌ها</span>
                            <kbd><Command aria-hidden="true" /> K</kbd>
                        </>
                    )}
                </button>
            </div>

            <nav
                className="lenya-workspace-sidebar-nav"
                aria-label="بخش‌های فضای کاری"
            >
                {groups.map((group, index) => {
                    const activeGroup = group.id === activeGroupId;
                    const GroupIcon = group.items[0]?.icon;
                    const expanded =
                        openGroups[group.id] ?? index === 0;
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
                                        <small>{group.description}</small>
                                    </span>
                                )}
                                {!collapsed && (
                                    <span className="lenya-workspace-nav-group-count">
                                        {group.items.length.toLocaleString('fa-IR')}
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
                                className="lenya-workspace-nav-items"
                                hidden={!expanded}
                            >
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
                                                title={item.title}
                                            >
                                                <Icon
                                                    aria-hidden="true"
                                                    className="lenya-workspace-nav-item-icon"
                                                />
                                                {!collapsed && (
                                                    <span>{item.title}</span>
                                                )}
                                            </button>
                                        );
                                    }

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            prefetch={
                                                !item.requiresActiveBranch ||
                                                (activeWorkspace?.active_branches_count ??
                                                    0) > 0
                                            }
                                            aria-current={
                                                active ? 'page' : undefined
                                            }
                                            aria-label={item.title}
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
                                                <span>{item.title}</span>
                                            )}
                                        </Link>
                                    );
                                })}
                            </div>
                        </section>
                    );
                })}
            </nav>

            <footer className="lenya-workspace-sidebar-footer">
                <div className="lenya-workspace-footer-status">
                    <span className="lenya-workspace-footer-icon" aria-hidden="true">
                        <GitBranch />
                    </span>
                    {!collapsed && (
                        <span className="lenya-workspace-footer-copy">
                            <strong>شعب فعال</strong>
                            <small>
                                {activeWorkspace
                                    ? activeWorkspace.active_branches_count.toLocaleString('fa-IR')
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
