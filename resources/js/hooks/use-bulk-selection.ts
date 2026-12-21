import { useCallback, useEffect, useMemo, useState } from 'react';

export type BulkSelection<T extends string | number> = {
    selectedIds: T[];
    validSelectedIds: T[];
    selectedCount: number;
    allSelected: boolean;
    toggle: (id: T, selected: boolean) => void;
    toggleAll: (selected: boolean) => void;
    clear: () => void;
};

/**
 * Shared page-scoped selection state for bulk actions.
 *
 * The hook never adds an identifier outside the current eligible set and
 * automatically drops selections that become stale after a filter, page,
 * account, role or workspace update.
 */
export function useBulkSelection<T extends string | number>(
    eligibleIds: readonly T[],
    scopeKey?: string | number,
): BulkSelection<T> {
    const [selectedIds, setSelectedIds] = useState<T[]>([]);
    const eligibleSet = useMemo(() => new Set(eligibleIds), [eligibleIds]);

    useEffect(() => {
        setSelectedIds([]);
    }, [scopeKey]);

    useEffect(() => {
        setSelectedIds((current) => {
            const next = current.filter((id) => eligibleSet.has(id));

            return next.length === current.length ? current : next;
        });
    }, [eligibleSet]);

    const validSelectedIds = useMemo(
        () => selectedIds.filter((id) => eligibleSet.has(id)),
        [eligibleSet, selectedIds],
    );

    const toggle = useCallback(
        (id: T, selected: boolean) => {
            if (!eligibleSet.has(id)) return;

            setSelectedIds((current) => {
                if (selected) {
                    return current.includes(id) ? current : [...current, id];
                }

                return current.filter((item) => item !== id);
            });
        },
        [eligibleSet],
    );

    const toggleAll = useCallback(
        (selected: boolean) => {
            setSelectedIds((current) => {
                if (!selected) {
                    return current.filter((id) => !eligibleSet.has(id));
                }

                const next = new Set(current);
                for (const id of eligibleIds) next.add(id);

                return [...next];
            });
        },
        [eligibleIds, eligibleSet],
    );

    const clear = useCallback(() => setSelectedIds([]), []);

    return {
        selectedIds,
        validSelectedIds,
        selectedCount: validSelectedIds.length,
        allSelected:
            eligibleIds.length > 0 &&
            eligibleIds.every((id) => validSelectedIds.includes(id)),
        toggle,
        toggleAll,
        clear,
    };
}
