const SESSION_FORM_DRAFT_VERSION = 1;
export const SESSION_FORM_DRAFT_TTL_MS = 12 * 60 * 60 * 1000;

type SessionDraftUserId = string | number;

type SessionDraftEnvelope = {
    version: number;
    userId: string;
    expiresAt: number;
    values: unknown;
};

function getSessionStorage(): Storage | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

function getScopedKey(
    namespace: string,
    userId: SessionDraftUserId | null | undefined,
): string | null {
    const normalizedUserId =
        userId === null || userId === undefined ? '' : String(userId).trim();

    if (!namespace.trim() || !normalizedUserId) {
        return null;
    }

    return namespace + ':user:' + encodeURIComponent(normalizedUserId);
}

function removeStoredDraft(storage: Storage, key: string): void {
    try {
        storage.removeItem(key);
    } catch {
        // Storage can be disabled or quota-limited; callers already handle null.
    }
}

export function readSessionFormDraft<T>(
    namespace: string,
    userId: SessionDraftUserId | null | undefined,
    validate: (value: unknown) => value is T,
    now = Date.now(),
): T | null {
    const storage = getSessionStorage();
    const key = getScopedKey(namespace, userId);

    if (storage === null || key === null) {
        return null;
    }

    try {
        const raw = storage.getItem(key);

        if (raw === null) {
            return null;
        }

        const parsed: unknown = JSON.parse(raw);

        if (
            parsed === null ||
            typeof parsed !== 'object' ||
            Array.isArray(parsed)
        ) {
            removeStoredDraft(storage, key);
            return null;
        }

        const envelope = parsed as SessionDraftEnvelope;

        if (
            envelope.version !== SESSION_FORM_DRAFT_VERSION ||
            envelope.userId !== String(userId) ||
            typeof envelope.expiresAt !== 'number' ||
            !Number.isFinite(envelope.expiresAt) ||
            envelope.expiresAt <= now ||
            !validate(envelope.values)
        ) {
            removeStoredDraft(storage, key);
            return null;
        }

        return envelope.values;
    } catch {
        removeStoredDraft(storage, key);
        return null;
    }
}

export function writeSessionFormDraft<T>(
    namespace: string,
    userId: SessionDraftUserId | null | undefined,
    values: T,
    ttlMs = SESSION_FORM_DRAFT_TTL_MS,
): boolean {
    const storage = getSessionStorage();
    const key = getScopedKey(namespace, userId);

    if (storage === null || key === null) {
        return false;
    }

    const duration =
        Number.isFinite(ttlMs) && ttlMs > 0
            ? Math.min(ttlMs, SESSION_FORM_DRAFT_TTL_MS)
            : SESSION_FORM_DRAFT_TTL_MS;

    try {
        storage.setItem(
            key,
            JSON.stringify({
                version: SESSION_FORM_DRAFT_VERSION,
                userId: String(userId),
                expiresAt: Date.now() + duration,
                values,
            }),
        );

        return true;
    } catch {
        return false;
    }
}

export function clearSessionFormDraft(
    namespace: string,
    userId: SessionDraftUserId | null | undefined,
): boolean {
    const storage = getSessionStorage();
    const key = getScopedKey(namespace, userId);

    if (storage === null || key === null) {
        return false;
    }

    try {
        storage.removeItem(key);
        return true;
    } catch {
        return false;
    }
}
