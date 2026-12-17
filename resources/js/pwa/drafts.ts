const DATABASE_NAME = 'lenya-pwa-local';
const DATABASE_VERSION = 1;
const STORE_NAME = 'drafts';
const SCOPE_INDEX = 'by-scope';
const USER_INDEX = 'by-user';
const EXPIRY_INDEX = 'by-expiry';
const DEFAULT_DRAFT_TTL_MS = 7 * 24 * 60 * 60 * 1000;
const MAX_DRAFTS_PER_SCOPE = 50;
const MAX_DRAFT_TITLE_LENGTH = 120;
const MAX_DRAFT_BODY_LENGTH = 20_000;

export type DraftScope = {
    userId: number | string;
    tenantId?: number | string | null;
    workspaceId?: number | string | null;
};

export type SaveDraftInput = {
    id?: string;
    title: string;
    body: string;
};

export type LocalDraft = {
    id: string;
    userId: string;
    tenantId: string | null;
    workspaceId: string | null;
    title: string;
    body: string;
    createdAt: number;
    updatedAt: number;
    expiresAt: number;
};

type StoredDraft = LocalDraft & {
    key: string;
    scopeKey: string;
};

let databasePromise: Promise<IDBDatabase> | null = null;

function normalizeIdentifier(
    value: number | string | null | undefined,
    required = false,
): string | null {
    if (value === null || value === undefined) {
        if (required) {
            throw new TypeError('A user ID is required for local drafts.');
        }

        return null;
    }

    const normalized = String(value).trim();

    if (!normalized || normalized.length > 128) {
        throw new TypeError('A local draft scope identifier is invalid.');
    }

    return normalized;
}

const DRAFT_CLEANUP_CHANNEL_NAME = 'lenya:pwa:draft-cleanup';

export type DraftCleanupChannel = {
    announceUserPurge: (userId: number | string) => void;
    close: () => void;
};

export function openDraftCleanupChannel(
    onUserPurge: (userId: string) => void,
): DraftCleanupChannel | null {
    if (typeof BroadcastChannel === 'undefined') {
        return null;
    }

    const channel = new BroadcastChannel(DRAFT_CLEANUP_CHANNEL_NAME);
    const handleMessage = (event: MessageEvent<unknown>): void => {
        if (typeof event.data !== 'object' || event.data === null) {
            return;
        }

        const message = event.data as {
            type?: unknown;
            userId?: unknown;
        };

        if (
            message.type !== 'PURGE_USER_DRAFTS' ||
            typeof message.userId !== 'string'
        ) {
            return;
        }

        const userId = message.userId.trim();

        if (!userId || userId.length > 128) {
            return;
        }

        onUserPurge(userId);
    };

    channel.addEventListener('message', handleMessage);

    return {
        announceUserPurge(userId) {
            const normalizedUserId = normalizeIdentifier(userId, true);

            if (normalizedUserId) {
                channel.postMessage({
                    type: 'PURGE_USER_DRAFTS',
                    userId: normalizedUserId,
                });
            }
        },
        close() {
            channel.removeEventListener('message', handleMessage);
            channel.close();
        },
    };
}

export function createDraftScopeKey(scope: DraftScope) {
    const userId = normalizeIdentifier(scope.userId, true);
    const tenantId = normalizeIdentifier(scope.tenantId);
    const workspaceId = normalizeIdentifier(scope.workspaceId);

    return JSON.stringify([userId, tenantId, workspaceId]);
}

function createDraftId(): string {
    if (
        typeof crypto === 'undefined' ||
        typeof crypto.getRandomValues !== 'function'
    ) {
        throw new Error(
            'Secure random values are unavailable in this browser.',
        );
    }

    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, (value) =>
        value.toString(16).padStart(2, '0'),
    ).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}

function openDatabase(): Promise<IDBDatabase> {
    if (typeof indexedDB === 'undefined') {
        return Promise.reject(
            new Error('Local drafts are not supported by this browser.'),
        );
    }

    if (databasePromise) {
        return databasePromise;
    }

    databasePromise = new Promise((resolve, reject) => {
        const request = indexedDB.open(DATABASE_NAME, DATABASE_VERSION);

        request.onupgradeneeded = () => {
            const database = request.result;

            if (!database.objectStoreNames.contains(STORE_NAME)) {
                const store = database.createObjectStore(STORE_NAME, {
                    keyPath: 'key',
                });

                store.createIndex(SCOPE_INDEX, 'scopeKey', {
                    unique: false,
                });
                store.createIndex(USER_INDEX, 'userId', {
                    unique: false,
                });
                store.createIndex(EXPIRY_INDEX, 'expiresAt', {
                    unique: false,
                });
            }
        };

        request.onsuccess = () => {
            const database = request.result;

            database.onversionchange = () => {
                database.close();
                databasePromise = null;
            };

            resolve(database);
        };

        request.onerror = () => {
            databasePromise = null;
            reject(
                request.error ??
                    new Error('Unable to open the local drafts database.'),
            );
        };
    });

    return databasePromise;
}

function publicDraft(record: StoredDraft): LocalDraft {
    return {
        id: record.id,
        userId: record.userId,
        tenantId: record.tenantId,
        workspaceId: record.workspaceId,
        title: record.title,
        body: record.body,
        createdAt: record.createdAt,
        updatedAt: record.updatedAt,
        expiresAt: record.expiresAt,
    };
}

function transactionError(transaction: IDBTransaction): Error {
    return (
        transaction.error ??
        new Error('The local drafts transaction could not be completed.')
    );
}

export async function saveLocalDraft(
    scope: DraftScope,
    input: SaveDraftInput,
): Promise<LocalDraft> {
    const scopeKey = createDraftScopeKey(scope);
    const userId = normalizeIdentifier(scope.userId, true) as string;
    const tenantId = normalizeIdentifier(scope.tenantId);
    const workspaceId = normalizeIdentifier(scope.workspaceId);
    const title = input.title.trim();
    const body = input.body;

    if (!title || title.length > MAX_DRAFT_TITLE_LENGTH) {
        throw new TypeError(
            'The draft title must contain between 1 and 120 characters.',
        );
    }

    if (typeof body !== 'string' || body.length > MAX_DRAFT_BODY_LENGTH) {
        throw new TypeError(
            'The draft body must be text no longer than 20,000 characters.',
        );
    }

    const id = input.id?.trim() || createDraftId();

    if (id.length > 128) {
        throw new TypeError('The local draft ID is invalid.');
    }

    const now = Date.now();
    const record: StoredDraft = {
        key: JSON.stringify([scopeKey, id]),
        scopeKey,
        id,
        userId,
        tenantId,
        workspaceId,
        title,
        body,
        createdAt: now,
        updatedAt: now,
        expiresAt: now + DEFAULT_DRAFT_TTL_MS,
    };

    const database = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        const existingRequest = store.index(SCOPE_INDEX).getAll(scopeKey);

        transaction.oncomplete = () => resolve(publicDraft(record));
        transaction.onerror = () => reject(transactionError(transaction));
        transaction.onabort = () => reject(transactionError(transaction));

        existingRequest.onsuccess = () => {
            const existing = existingRequest.result as StoredDraft[];
            const expired = existing.filter((draft) => draft.expiresAt <= now);
            const retained = existing
                .filter(
                    (draft) =>
                        draft.key !== record.key && draft.expiresAt > now,
                )
                .sort((left, right) => right.updatedAt - left.updatedAt);

            for (const draft of expired) {
                store.delete(draft.key);
            }

            for (const draft of retained.slice(MAX_DRAFTS_PER_SCOPE - 1)) {
                store.delete(draft.key);
            }

            store.put(record);
        };
    });
}

export async function listLocalDrafts(
    scope: DraftScope,
): Promise<LocalDraft[]> {
    const scopeKey = createDraftScopeKey(scope);
    const database = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        const request = store.index(SCOPE_INDEX).getAll(scopeKey);
        let drafts: LocalDraft[] = [];

        transaction.oncomplete = () => resolve(drafts);
        transaction.onerror = () => reject(transactionError(transaction));
        transaction.onabort = () => reject(transactionError(transaction));

        request.onsuccess = () => {
            const now = Date.now();
            const records = request.result as StoredDraft[];

            for (const record of records) {
                if (record.expiresAt <= now) {
                    store.delete(record.key);
                }
            }

            drafts = records
                .filter((record) => record.expiresAt > now)
                .sort((left, right) => right.updatedAt - left.updatedAt)
                .map(publicDraft);
        };
    });
}

export async function getLocalDraft(
    scope: DraftScope,
    id: string,
): Promise<LocalDraft | null> {
    const scopeKey = createDraftScopeKey(scope);
    const database = await openDatabase();
    const key = JSON.stringify([scopeKey, id]);

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        const request = store.get(key);
        let draft: LocalDraft | null = null;

        transaction.oncomplete = () => resolve(draft);
        transaction.onerror = () => reject(transactionError(transaction));
        transaction.onabort = () => reject(transactionError(transaction));

        request.onsuccess = () => {
            const record = request.result as StoredDraft | undefined;

            if (!record || record.scopeKey !== scopeKey) {
                return;
            }

            if (record.expiresAt <= Date.now()) {
                store.delete(record.key);
                return;
            }

            draft = publicDraft(record);
        };
    });
}

export async function deleteLocalDraft(
    scope: DraftScope,
    id: string,
): Promise<boolean> {
    const scopeKey = createDraftScopeKey(scope);
    const database = await openDatabase();
    const key = JSON.stringify([scopeKey, id]);

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        const request = store.get(key);
        let deleted = false;

        transaction.oncomplete = () => resolve(deleted);
        transaction.onerror = () => reject(transactionError(transaction));
        transaction.onabort = () => reject(transactionError(transaction));

        request.onsuccess = () => {
            const record = request.result as StoredDraft | undefined;

            if (record?.scopeKey === scopeKey) {
                store.delete(key);
                deleted = true;
            }
        };
    });
}

function deleteByIndex(
    indexName: string,
    query: IDBValidKey | IDBKeyRange,
): Promise<number> {
    return openDatabase().then(
        (database) =>
            new Promise((resolve, reject) => {
                const transaction = database.transaction(
                    STORE_NAME,
                    'readwrite',
                );
                const index = transaction
                    .objectStore(STORE_NAME)
                    .index(indexName);
                const request = index.openCursor(query);
                let deleted = 0;

                transaction.oncomplete = () => resolve(deleted);
                transaction.onerror = () =>
                    reject(transactionError(transaction));
                transaction.onabort = () =>
                    reject(transactionError(transaction));

                request.onsuccess = () => {
                    const cursor = request.result;

                    if (!cursor) {
                        return;
                    }

                    cursor.delete();
                    deleted += 1;
                    cursor.continue();
                };
            }),
    );
}

export function purgeDraftsForScope(scope: DraftScope): Promise<number> {
    return deleteByIndex(SCOPE_INDEX, createDraftScopeKey(scope));
}

export function purgeDraftsForUser(userId: number | string): Promise<number> {
    const normalizedUserId = normalizeIdentifier(userId, true) as string;

    return deleteByIndex(USER_INDEX, normalizedUserId);
}

export function purgeExpiredDrafts(now = Date.now()): Promise<number> {
    if (typeof IDBKeyRange === 'undefined') {
        return Promise.resolve(0);
    }

    return deleteByIndex(EXPIRY_INDEX, IDBKeyRange.upperBound(now));
}
