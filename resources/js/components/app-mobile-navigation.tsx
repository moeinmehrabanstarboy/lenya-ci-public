import { Link, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';

import '../../css/app-navigation.css';

type Props = {
    onOpenCommandCenter: () => void;
};

export function AppMobileNavigation({
    onOpenCommandCenter,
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

    const coreGroup = groups.find((group) => group.id === 'core');
    const activeGroup = groups.find(
        (group) =>
            group.id !== 'core' &&
            group.items.some((item) => isCurrentOrParentUrl(item.href)),
    );
    const activeShortcut =
        activeGroup?.items.find((item) =>
            isCurrentOrParentUrl(item.href),
        ) ?? activeGroup?.items[0];
    const secondaryGroup = groups.find(
        (group) =>
            group.id !== 'core' && group.id !== activeGroup?.id,
    );

    const candidates = [
        coreGroup?.items.find((item) => item.href === '/dashboard'),
        activeShortcut,
        secondaryGroup?.items[0],
        coreGroup?.items.find((item) => item.href === '/plans'),
        ...groups.flatMap((group) => group.items),
    ];
    const shortcuts = candidates
        .filter((item): item is ShortcutItem => item !== undefined)
        .filter(
            (item, index, list) =>
                list.findIndex((candidate) => candidate.href === item.href) ===
                index,
        )
        .slice(0, 3);

    function needsBranchSetup(item: ShortcutItem) {
        return (
            item.requiresActiveBranch &&
            activeWorkspace !== null &&
            activeWorkspace.active_branches_count === 0
        );
    }

    return (
        <>
            <nav className="lenya-mobile-dock" aria-label="ناوبری سریع">
                {shortcuts.map((item) => {
                    const Icon = item.icon;
                    const active = isCurrentOrParentUrl(item.href);

                    if (needsBranchSetup(item)) {
                        return (
                            <button
                                key={item.href}
                                type="button"
                                className="lenya-mobile-dock-item"
                                onClick={() => setBranchGuideOpen(true)}
                                aria-label={item.title}
                            >
                                <Icon aria-hidden="true" />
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
                                (activeWorkspace?.active_branches_count ?? 0) >
                                    0
                            }
                            aria-current={active ? 'page' : undefined}
                            className={
                                'lenya-mobile-dock-item' +
                                (active ? ' is-active' : '')
                            }
                        >
                            <Icon aria-hidden="true" />
                            <span>{item.title}</span>
                        </Link>
                    );
                })}
                <button
                    type="button"
                    className="lenya-mobile-dock-item lenya-mobile-dock-command"
                    onClick={onOpenCommandCenter}
                    aria-label="بازکردن همه بخش‌ها"
                    aria-haspopup="dialog"
                >
                    <Search aria-hidden="true" />
                    <span>همه</span>
                </button>
            </nav>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                workspace={activeWorkspace}
            />
        </>
    );
}
