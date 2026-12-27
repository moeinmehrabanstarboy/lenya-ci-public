export type ScanSource = 'camera' | 'hid' | string;

export type ScanValue = {
    value: string;
    format?: string;
    source?: ScanSource;
};

export type ScanProduct = {
    id: number | string;
    name?: string;
    sku?: string;
    type?: string;
    unit?: string;
    barcode?: string;
    remaining_quantity?: string | null;
    gs1?: Record<string, string> | null;
};

export type ScanMatch = {
    status?: 'matched' | 'unknown' | 'inactive' | 'ambiguous' | 'error' | string;
    product?: ScanProduct;
    matched_by?: string;
    message?: string;
};

export type ScanQueueLine = {
    id: string;
    identity: string;
    dedupeIdentity: string;
    productId: string | null;
    sku: string | null;
    name: string | null;
    barcode: string;
    lastBarcode: string;
    scannedValues: string[];
    scannedCodes: { value: string; format: string | null }[];
    remainingQuantity: string | null;
    gs1: Record<string, string> | null;
    serialized: boolean;
    matchedBy: string | null;
    format: string | null;
    source: ScanSource;
    status: 'matched' | 'unknown' | 'error';
    error: string | null;
    quantity: string;
    firstScannedAt: number;
    lastScannedAt: number;
};

export function normalizeScanValue(value: string): string;
export function canonicalBarcodeFormat(format?: string | null): string | null;
export function hasValidMod10CheckDigit(value: string): boolean;
export function parseGs1ElementString(value: string): Record<string, string>;

export type PreparedGs1ResolverValue = {
    isGs1: boolean;
    resolverValue: string | null;
    internalAis: string[];
};

/** Returns true for GS1 organization-specific application identifiers 90–99. */
export function isGs1InternalAi(ai: string): boolean;

/**
 * Returns true when a parsed GS1 object contains any non-GTIN identifier or
 * supplemental field that must not be discarded by a product/quantity-only
 * draft adapter.
 */
export function hasGs1SupplementalMetadata(
    gs1?: Record<string, string> | null,
): boolean;

/**
 * Parses a GS1 element string and excludes organization-specific AIs 90–99
 * from the value intended for the server-side barcode resolver.
 */
export function prepareGs1ResolverValue(
    input: string,
    format?: string | null,
): PreparedGs1ResolverValue;
export function validateScanValue(
    value: string,
    format?: string | null,
): { value: string; format: string | null; kind: 'opaque-payload' | 'product-code' };

export class MultiScanSession {
    constructor(options?: {
        duplicatePolicy?: 'increment' | 'separate' | 'ignore';
        maxEntries?: number;
        historyLimit?: number;
        dedupeWindowMs?: number;
    });
    readonly totalQuantity: number;
    readonly uniqueCount: number;
    readonly queue: ScanQueueLine[];
    status: 'running' | 'paused' | 'completed' | 'cancelled';
    scannedCount: number;
    add(
        value: ScanValue,
        match?: ScanMatch | null,
        now?: number,
    ): { status: string; line?: ScanQueueLine };
    setQuantity(lineId: string, quantity: string): boolean;
    remove(lineId: string): boolean;
    removeMany(lineIds: string[]): number;
    undo(): boolean;
    pause(): boolean;
    resume(): boolean;
    cancel(): boolean;
    complete(): ScanQueueLine[] | null;
}

export class KeyboardWedgeAdapter {
    constructor(options?: {
        minLength?: number;
        maxLength?: number;
        maxInterKeyDelayMs?: number;
        terminators?: string[];
    });
    buffer: string;
    reset(): void;
    push(
        key: string,
        timestamp?: number,
        modifiers?: {
            ctrlKey?: boolean;
            metaKey?: boolean;
            altKey?: boolean;
            isComposing?: boolean;
        },
    ): {
        handled: boolean;
        buffer: string;
        scan: string | null;
        overflow?: boolean;
    };
}
