import { Link, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useId, useMemo, useState } from 'react';

import {
    buildShortcutGroups,
    type ShortcutItem,
} from '@/components/app-top-navigation';
import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Tenancy } from '@/types';
import { normalizeLocale, localeDirection, translate } from '@/lib/locale';
import {
    DEFAULT_NAVIGATION_PREFERENCES,
    type NavigationShortcutPreferences,
} from '@/lib/navigation-preferences';

import '../../css/app-navigation.css';

type Props = {
    onOpenCommandCenter: () => void;
};

export function AppMobileNavigation({ onOpenCommandCenter }: Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const {
        tenancy,
        locale: localePreference,
        uxPreferences,
    } = usePage<{
        tenancy: Tenancy;
        locale?: string;
        uxPreferences?: {
            navigation?: NavigationShortcutPreferences;
        };
    }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const branchGuideDialogId = useId();

    const activeWorkspace =
        tenancy.workspaces.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ?? null;
    const canCreateWorkspace =
        tenancy.subscription?.businessWorkspace.canCreate ?? false;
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
        .filter((item) => !isCurrentOrParentUrl(item.href));

    const coreGroup = groups.find((group) => group.id === 'core');
    const activeGroup = groups.find(
        (group) =>
            group.id !== 'core' &&
            group.items.some((item) => isCurrentOrParentUrl(item.href)),
    );
    const activeShortcut =
        activeGroup?.items.find((item) => isCurrentOrParentUrl(item.href)) ??
        activeGroup?.items[0];
    const secondaryGroup = groups.find(
        (group) => group.id !== 'core' && group.id !== activeGroup?.id,
    );

    const candidates = [
        coreGroup?.items.find((item) => item.href === '/dashboard'),
        coreGroup?.items.find((item) => item.href === '/club'),
        ...pinnedShortcuts,
        activeShortcut,
        ...recentShortcuts,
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
            <nav
                className="lenya-mobile-dock"
                aria-label={translate(locale, 'navigation.quick')}
                dir={direction}
            >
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
                                aria-haspopup="dialog"
                                aria-expanded={branchGuideOpen}
                                aria-controls={branchGuideDialogId}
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
                                (item.featured ? ' is-featured' : '') +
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
                    aria-label={translate(locale, 'navigation.openAll')}
                    aria-haspopup="dialog"
                >
                    <Search aria-hidden="true" />
                    <span>{translate(locale, 'navigation.all')}</span>
                </button>
            </nav>

            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                dialogId={branchGuideDialogId}
                workspace={activeWorkspace}
            />
        </>
    );
}
