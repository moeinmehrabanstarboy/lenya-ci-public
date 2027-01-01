import { useCallback, useState } from 'react';

import { appendUndoRedoHistory } from '@/lib/undo-redo-history';

export type UndoRedoController<T> = {
    canUndo: boolean;
    canRedo: boolean;
    undo: () => void;
    redo: () => void;
    commit: (nextValue: T) => void;
    reset: () => void;
};

/**
 * Bounded in-memory undo/redo history for reversible UI state.
 * Call commit only after a complete, validated next state has been produced.
 */
export function useUndoRedo<T>(
    currentValue: T,
    onChange: (value: T) => void,
    cloneValue: (value: T) => T,
    maxHistory = 20,
): UndoRedoController<T> {
    const [past, setPast] = useState<T[]>([]);
    const [future, setFuture] = useState<T[]>([]);

    const commit = useCallback(
        (nextValue: T) => {
            setPast((current) =>
                appendUndoRedoHistory(
                    current,
                    cloneValue(currentValue),
                    maxHistory,
                ),
            );
            setFuture([]);
            onChange(cloneValue(nextValue));
        },
        [cloneValue, currentValue, maxHistory, onChange],
    );

    const undo = useCallback(() => {
        if (past.length === 0) return;

        const previous = past[past.length - 1];
        setPast((current) => current.slice(0, -1));
        setFuture((current) =>
            appendUndoRedoHistory(
                current,
                cloneValue(currentValue),
                maxHistory,
            ),
        );
        onChange(cloneValue(previous));
    }, [cloneValue, currentValue, maxHistory, onChange, past]);

    const redo = useCallback(() => {
        if (future.length === 0) return;

        const next = future[future.length - 1];
        setFuture((current) => current.slice(0, -1));
        setPast((current) =>
            appendUndoRedoHistory(
                current,
                cloneValue(currentValue),
                maxHistory,
            ),
        );
        onChange(cloneValue(next));
    }, [cloneValue, currentValue, maxHistory, onChange, future]);

    const reset = useCallback(() => {
        setPast([]);
        setFuture([]);
    }, []);

    return {
        canUndo: past.length > 0,
        canRedo: future.length > 0,
        undo,
        redo,
        commit,
        reset,
    };
}
