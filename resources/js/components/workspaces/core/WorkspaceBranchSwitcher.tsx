import { router } from '@inertiajs/react';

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
    if (!Array.isArray(branches) || branches.length <= 1) return null;

    return (
        <label className="inline-flex min-w-0 items-center gap-2 rounded-xl border bg-background/80 px-3 py-2 text-sm">
            <span className="shrink-0 text-xs text-muted-foreground">
                شعبه فعال
            </span>
            <select
                aria-label="انتخاب شعبه فعال"
                className="lenya-branch-switch-select min-h-11 h-11 max-w-48 min-w-0 bg-transparent text-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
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
                        {branch.isMain ? ' · شعبه اصلی' : ''}
                    </option>
                ))}
            </select>
        </label>
    );
}
