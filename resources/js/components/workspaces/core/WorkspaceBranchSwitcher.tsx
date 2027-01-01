import { router, usePage } from '@inertiajs/react';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type BranchOption = {
    id: number;
    name: string;
    code: string;
    isMain: boolean;
    isActive: boolean;
};

type Props = {
    workspaceId: number;
    currentBranchId: number;
    vertical: 'gaming' | 'hospitality' | 'restaurant';
    branches: BranchOption[];
};

export default function WorkspaceBranchSwitcher({
    workspaceId,
    currentBranchId,
    vertical,
    branches,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);

    if (!Array.isArray(branches) || branches.length <= 1) return null;

    return (
        <label
            dir={direction}
            className="inline-flex min-w-0 items-center gap-2 rounded-xl border bg-background/80 px-3 py-2 text-sm"
        >
            <span className="shrink-0 text-xs text-muted-foreground">
                {translate(locale, 'branch.switcher.label')}
            </span>
            <select
                aria-label={translate(locale, 'branch.switcher.aria')}
                className="lenya-branch-switch-select h-11 min-h-11 max-w-48 min-w-0 bg-transparent text-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
                value={String(currentBranchId)}
                onChange={(event) => {
                    const nextBranchId = Number(event.currentTarget.value);
                    if (
                        !Number.isInteger(nextBranchId) ||
                        nextBranchId < 1 ||
                        nextBranchId === currentBranchId
                    ) {
                        return;
                    }

                    router.get(
                        '/workspaces/' +
                            workspaceId +
                            '/branches/' +
                            nextBranchId +
                            '/' +
                            vertical,
                        {},
                        {
                            preserveScroll: false,
                            preserveState: false,
                        },
                    );
                }}
            >
                {branches.map((branch) => (
                    <option key={branch.id} value={branch.id}>
                        {branch.name}
                        {branch.isMain
                            ? ' · ' + translate(locale, 'branch.switcher.main')
                            : ''}
                    </option>
                ))}
            </select>
        </label>
    );
}
