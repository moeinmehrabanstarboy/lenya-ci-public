import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useMemo, useState } from 'react';

import AppLogo from '@/components/app-logo';
import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';

import '../../css/app-navigation.css';

export function AppWorkspaceNavigation() {
    const { isCurrentUrl } = useCurrentUrl();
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

    function needsBranchSetup(item: ShortcutItem) {
        return (
            item.requiresActiveBranch &&
            activeWorkspace !== null &&
            activeWorkspace.active_branches_count === 0
        );
    }

    return (
        <>
            <div className="lenya-workspace-sidebar-brand">
                <Link
                    href="/dashboard"
                    prefetch
                    aria-label="رفتن به داشبورد لنیا"
                >
                    <AppLogo />
                </Link>
            </div>

            <nav className="lenya-workspace-sidebar-nav" aria-label="بخش‌های فضای کاری">
                {groups.map((group, index) => {
                    const activeGroup = group.items.some((item) =>
                        isCurrentUrl(item.href),
                    );

                    return (
                        <details
                            key={group.id}
                            className="lenya-workspace-nav-group"
                            open={activeGroup || index === 0}
                        >
                            <summary>
                                <span>
                                    <strong>{group.title}</strong>
                                    <small>{group.description}</small>
                                </span>
                                <ChevronDown aria-hidden="true" className="size-4" />
                            </summary>
                            <div className="lenya-workspace-nav-items">
                                {group.items.map((item) => {
                                    const Icon = item.icon;
                                    const active = isCurrentUrl(item.href);

                                    if (needsBranchSetup(item)) {
                                        return (
                                            <button
                                                key={item.href}
                                                type="button"
                                                className="lenya-workspace-nav-item"
                                                onClick={() => setBranchGuideOpen(true)}
                                            >
                                                <Icon aria-hidden="true" className="size-4 shrink-0" />
                                                <span>{item.title}</span>
                                            </button>
                                        );
                                    }

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            prefetch={
                                                !item.requiresActiveBranch ||
                                                (activeWorkspace?.active_branches_count ?? 0) > 0
                                            }
                                            aria-current={active ? 'page' : undefined}
                                            className={
                                                'lenya-workspace-nav-item' +
                                                (active ? ' is-active' : '')
                                            }
                                        >
                                            <Icon aria-hidden="true" className="size-4 shrink-0" />
                                            <span>{item.title}</span>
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
