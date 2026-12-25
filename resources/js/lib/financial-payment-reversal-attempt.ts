type StoredReversalAttempt = {
    signatureHash: string;
    idempotencyKey: string;
};

const createIdempotencyKey = (): string =>
    globalThis.crypto?.randomUUID?.() ??
    'financial-reversal-' +
        Date.now() +
        '-' +
        Math.random().toString(36).slice(2);

async function fingerprintReason(reason: string): Promise<string | null> {
    const subtle = globalThis.crypto?.subtle;
    if (!subtle) {
        return null;
    }

    const digest = await subtle.digest(
        'SHA-256',
        new TextEncoder().encode(reason),
    );

    return Array.from(new Uint8Array(digest))
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}

/**
 * Reuse the same reversal key after a retry or page reload without storing
 * the financial reason itself in browser storage.
 */
export async function getFinancialPaymentReversalAttempt(
    storageKey: string,
    reason: string,
): Promise<string> {
    const signatureHash = await fingerprintReason(reason).catch(() => null);
    if (!signatureHash) {
        return createIdempotencyKey();
    }

    try {
        const storedAttempt = JSON.parse(
            sessionStorage.getItem(storageKey) ?? 'null',
        ) as Partial<StoredReversalAttempt> | null;

        if (
            storedAttempt?.signatureHash === signatureHash &&
            typeof storedAttempt.idempotencyKey === 'string' &&
            /^[A-Za-z0-9._:-]{16,100}$/.test(storedAttempt.idempotencyKey)
        ) {
            return storedAttempt.idempotencyKey;
        }
    } catch {
        // Storage can be unavailable in hardened or private browser contexts.
    }

    const idempotencyKey = createIdempotencyKey();

    try {
        sessionStorage.setItem(
            storageKey,
            JSON.stringify({ signatureHash, idempotencyKey }),
        );
    } catch {
        // Keep the current attempt usable even when browser storage is blocked.
    }

    return idempotencyKey;
}

export function clearFinancialPaymentReversalAttempt(
    storageKey: string,
): void {
    try {
        sessionStorage.removeItem(storageKey);
    } catch {
        // A successful server response remains authoritative.
    }
}
