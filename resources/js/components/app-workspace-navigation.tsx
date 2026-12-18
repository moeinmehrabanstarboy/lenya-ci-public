import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, PanelRightClose, PanelRightOpen } from 'lucide-react';
import { useMemo, useState } from 'react';

import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';

import '../../css/app-navigation.css';

type Props = {
    collapsed: boolean;
    onToggleCollapsed: () => void;
};

export function AppWorkspaceNavigation({
    collapsed,
    onToggleCollapsed,
}: Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { tenancy } = usePage<{ tenancy: Tenancy }>().props;
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);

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

    return (
        <>
            <div className="lenya-workspace-sidebar-header">
                <div className="lenya-workspace-sidebar-heading">
                    <span>فضای کاری</span>
                    <strong title={activeWorkspace?.name ?? 'مرکز مدیریت'}>
                        {activeWorkspace?.name ?? 'مرکز مدیریت'}
                    </strong>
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

            <nav
                className="lenya-workspace-sidebar-nav"
                aria-label="بخش‌های فضای کاری"
            >
                {groups.map((group, index) => {
                    const activeGroup = group.items.some((item) =>
                        isActive(item.href),
                    );
                    const GroupIcon = group.items[0]?.icon;

                    return (
                        <details
                            key={group.id}
                            className="lenya-workspace-nav-group"
                            open={activeGroup || index === 0}
                        >
                            <summary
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
                                <ChevronDown
                                    aria-hidden="true"
                                    className="lenya-workspace-nav-group-chevron"
                                />
                            </summary>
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
                        </details>
                    );
                })}
            </nav>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                workspace={activeWorkspace}
            />
        </>
    );
}
