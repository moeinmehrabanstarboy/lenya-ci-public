/**
 * Append a value to an undo/redo history while keeping a predictable capacity.
 * Invalid limits fall back to the default instead of making history unbounded.
 */
export function appendUndoRedoHistory<T>(
    history: readonly T[],
    nextValue: T,
    maxHistory = 20,
): T[] {
    const limit = Number.isFinite(maxHistory)
        ? Math.max(1, Math.floor(maxHistory))
        : 20;
    const retainedEntries = limit - 1;
    const start = Math.max(0, history.length - retainedEntries);

    return [...history.slice(start), nextValue];
}
