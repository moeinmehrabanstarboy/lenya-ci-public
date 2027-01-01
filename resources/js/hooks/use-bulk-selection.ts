import { useCallback, useEffect, useMemo, useState } from 'react';

export type BulkSelection<T extends string | number> = {
    selectedIds: T[];
    validSelectedIds: T[];
    selectedCount: number;
    maxSelection: number;
    selectionLimitReached: boolean;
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
    maxSelection = 50,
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
                    if (current.includes(id)) return current;
                    if (current.length >= maxSelection) return current;

                    return [...current, id];
                }

                return current.filter((item) => item !== id);
            });
        },
        [eligibleSet, maxSelection],
    );

    const toggleAll = useCallback(
        (selected: boolean) => {
            setSelectedIds((current) => {
                if (!selected) {
                    return current.filter((id) => !eligibleSet.has(id));
                }

                const next = new Set(
                    current.filter((id) => eligibleSet.has(id)),
                );
                for (const id of eligibleIds) {
                    if (next.size >= maxSelection) break;
                    next.add(id);
                }

                return [...next];
            });
        },
        [eligibleIds, eligibleSet, maxSelection],
    );

    const clear = useCallback(() => setSelectedIds([]), []);

    return {
        selectedIds,
        validSelectedIds,
        selectedCount: validSelectedIds.length,
        maxSelection,
        selectionLimitReached: validSelectedIds.length >= maxSelection,
        allSelected:
            eligibleIds.length > 0 &&
            eligibleIds.length <= maxSelection &&
            eligibleIds.every((id) => validSelectedIds.includes(id)),
        toggle,
        toggleAll,
        clear,
    };
}
