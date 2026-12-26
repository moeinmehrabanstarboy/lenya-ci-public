const MAX_SCAN_LENGTH = 512;
const CAMERA_DEDUPE_WINDOW_MS = 850;

const FORMAT_ALIASES = new Map([
    ['EAN13', 'EAN-13'], ['EAN8', 'EAN-8'], ['UPCA', 'UPC-A'],
    ['UPCE', 'UPC-E'], ['CODE128', 'Code 128'], ['CODE39', 'Code 39'],
    ['ITF', 'ITF'], ['ITF14', 'ITF-14'], ['GS1128', 'GS1-128'],
    ['CODE93', 'Code 93'],
    ['MICROQRCODE', 'Micro QR Code'],
    ['PDF417', 'PDF417'],
    ['AZTEC', 'Aztec'],
    ['DATABAR', 'GS1 DataBar'],
    ['GS1DATABAR', 'GS1 DataBar'],
    ['DATABAREXP', 'GS1 DataBar Expanded'],
    ['DATABAREXPANDED', 'GS1 DataBar Expanded'],
    ['GS1DATABAREXP', 'GS1 DataBar Expanded'],
    ['GS1DATABAREXPANDED', 'GS1 DataBar Expanded'],
    ['DATABARLTD', 'GS1 DataBar Limited'],
    ['DATABARLIMITED', 'GS1 DataBar Limited'],
    ['GS1DATABARLTD', 'GS1 DataBar Limited'],
    ['GS1DATABARLIMITED', 'GS1 DataBar Limited'],
    ['QRCODE', 'QR Code'], ['DATAMATRIX', 'Data Matrix'],
]);

const GS1_FIXED_LENGTHS = Object.freeze({
    '00': 18, '01': 14, '02': 14, '11': 6, '12': 6,
    '13': 6, '15': 6, '16': 6, '17': 6, '20': 2,
});
const GS1_VARIABLE_MAX_LENGTHS = Object.freeze({
    '10': 20, '21': 20, '30': 8, '37': 8, '240': 30, '241': 30,
});

export function normalizeScanValue(input) {
    if (typeof input !== 'string') throw new TypeError('Barcode values must be strings.');
    return input.replace(/(?:\r\n|[\r\n])+$/u, '');
}

export function canonicalBarcodeFormat(format) {
    if (typeof format !== 'string' || format.trim() === '') return null;
    const key = format.toUpperCase().replace(/[^A-Z0-9]/gu, '');
    return FORMAT_ALIASES.get(key) ?? null;
}

export function hasValidMod10CheckDigit(value) {
    if (!/^\d+$/u.test(value) || value.length < 2) return false;
    const body = value.slice(0, -1);
    const expected = Number(value.at(-1));
    let sum = 0;
    let weight = 3;
    for (let index = body.length - 1; index >= 0; index -= 1) {
        sum += Number(body[index]) * weight;
        weight = weight === 3 ? 1 : 3;
    }
    return (10 - (sum % 10)) % 10 === expected;
}

function isValidUpcE(value) {
    if (!/^[01]\d{7}$/u.test(value)) return false;
    const numberSystem = value[0];
    const digits = value.slice(1, 7);
    const [d1, d2, d3, d4, d5, d6] = digits;
    const expanded = Number(d6) <= 2
        ? numberSystem + d1 + d2 + d6 + '0000' + d3 + d4 + d5
        : Number(d6) === 3
          ? numberSystem + d1 + d2 + d3 + '00000' + d4 + d5
          : Number(d6) === 4
            ? numberSystem + d1 + d2 + d3 + d4 + '00000' + d5
            : numberSystem + d1 + d2 + d3 + d4 + d5 + '0000' + d6;
    return hasValidMod10CheckDigit(expanded + value[7]);
}

function gs1Metadata(ai) {
    if (Object.hasOwn(GS1_FIXED_LENGTHS, ai)) {
        return { fixed: GS1_FIXED_LENGTHS[ai], max: GS1_FIXED_LENGTHS[ai], numeric: true };
    }
    if (Object.hasOwn(GS1_VARIABLE_MAX_LENGTHS, ai)) {
        return {
            fixed: null,
            max: GS1_VARIABLE_MAX_LENGTHS[ai],
            numeric: ai === '30' || ai === '37',
        };
    }
    throw new Error('Unsupported GS1 application identifier: ' + ai);
}

function validateGs1Data(ai, value, metadata) {
    const length = value.length;
    if (
        length < 1 ||
        length > metadata.max ||
        (metadata.fixed !== null && length !== metadata.fixed) ||
        (metadata.numeric && !/^\d+$/u.test(value))
    ) {
        throw new Error('Invalid GS1 data for application identifier: ' + ai);
    }
}

export function parseGs1ElementString(input) {
    let value = normalizeScanValue(input);
    if (value.startsWith(']C1')) value = value.slice(3);
    const result = {};
    const knownAis = [
        ...Object.keys(GS1_FIXED_LENGTHS),
        ...Object.keys(GS1_VARIABLE_MAX_LENGTHS),
    ].sort((left, right) => right.length - left.length);

    if (value.startsWith('(')) {
        let offset = 0;
        while (offset < value.length) {
            const match = /^\((\d{2,4})\)/u.exec(value.slice(offset));
            if (!match) throw new Error('Malformed parenthesized GS1 element string.');
            const ai = match[1];
            offset += match[0].length;
            const metadata = gs1Metadata(ai);
            const next = value.indexOf('(', offset);
            const end = next === -1 ? value.length : next;
            const data = value.slice(offset, end);
            validateGs1Data(ai, data, metadata);
            result[ai] = data;
            offset = end;
        }
        return result;
    }

    let offset = 0;
    while (offset < value.length) {
        if (value[offset] === '\x1d') {
            offset += 1;
            continue;
        }
        const ai = knownAis.find((candidate) => value.startsWith(candidate, offset));
        if (!ai) throw new Error('Unsupported GS1 application identifier.');
        offset += ai.length;
        const metadata = gs1Metadata(ai);
        let data;
        if (metadata.fixed !== null) {
            data = value.slice(offset, offset + metadata.fixed);
            if (data.length !== metadata.fixed) {
                throw new Error('Incomplete fixed-length GS1 element.');
            }
            offset += metadata.fixed;
        } else {
            const separator = value.indexOf('\x1d', offset);
            const end = separator === -1 ? value.length : separator;
            data = value.slice(offset, end);
            offset = end;
        }
        validateGs1Data(ai, data, metadata);
        result[ai] = data;
    }
    return result;
}

export function validateScanValue(input, format = null) {
    const value = normalizeScanValue(input);
    const canonical = canonicalBarcodeFormat(format);
    if (
        value.length < 1 ||
        value.length > MAX_SCAN_LENGTH ||
        /[\u0000-\u0008\u000b\u000c\u000e-\u001c\u001e-\u001f]/u.test(value)
    ) {
        throw new Error('Invalid, empty, or excessively long scan value.');
    }
    if (format && !canonical) throw new Error('Unsupported barcode format.');

    let valid = true;
    switch (canonical) {
        case 'EAN-13':
            valid = /^\d{13}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'EAN-8':
            valid = /^\d{8}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'UPC-A':
            valid = /^\d{12}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'UPC-E':
            valid = isValidUpcE(value);
            break;
        case 'Code 128':
            valid = /^[\x20-\x7e]{1,128}$/u.test(value) || value.includes('\x1d');
            break;
        case 'Code 39':
            valid = /^[0-9A-Z .\/+\-$%]{1,80}$/u.test(value);
            break;
        case 'Code 93':
            valid = /^[\x20-\x7e]{1,128}$/u.test(value);
            break;
        case 'ITF':
            valid = /^\d{2,80}$/u.test(value) && value.length % 2 === 0;
            break;
        case 'ITF-14':
            valid = /^\d{14}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'GS1-128':
            try {
                valid = Object.keys(parseGs1ElementString(value)).length > 0;
            } catch {
                valid = false;
            }
            break;
        case 'QR Code':
        case 'Micro QR Code':
        case 'Data Matrix':
        case 'PDF417':
        case 'Aztec':
        case 'GS1 DataBar':
        case 'GS1 DataBar Expanded':
        case 'GS1 DataBar Limited':
        case null:
            break;
        default:
            valid = false;
    }
    if (!valid) throw new Error('The scanned value does not match the detected format.');
    return {
        value,
        format: canonical,
        kind: [
            'QR Code',
            'Micro QR Code',
            'Data Matrix',
            'PDF417',
            'Aztec',
        ].includes(canonical)
            ? 'opaque-payload'
            : 'product-code',
    };
}

function cloneLine(line) {
    return { ...line };
}

export class MultiScanSession {
    constructor({
        duplicatePolicy = 'increment',
        maxEntries = 2000,
        historyLimit = 100,
        dedupeWindowMs = CAMERA_DEDUPE_WINDOW_MS,
    } = {}) {
        if (!['increment', 'separate', 'ignore'].includes(duplicatePolicy)) {
            throw new TypeError('Unknown duplicate scan policy.');
        }
        this.duplicatePolicy = duplicatePolicy;
        this.maxEntries = Math.max(1, Math.min(Number(maxEntries) || 2000, 10000));
        this.historyLimit = Math.max(1, Math.min(Number(historyLimit) || 100, 500));
        this.dedupeWindowMs = Math.max(0, Number(dedupeWindowMs) || 0);
        this.status = 'running';
        this.lines = [];
        this.scannedCount = 0;
        this.sequence = 0;
        this.history = [];
        this.recentCameraValues = new Map();
    }

    get totalQuantity() {
        return this.lines.reduce((total, line) => total + Number(line.quantity), 0);
    }
    get uniqueCount() {
        return this.lines.length;
    }
    get queue() {
        return this.lines.map(cloneLine);
    }

    snapshot() {
        this.history.push({
            lines: this.lines.map(cloneLine),
            scannedCount: this.scannedCount,
            sequence: this.sequence,
        });
        if (this.history.length > this.historyLimit) this.history.shift();
    }

    add(result, match = null, now = Date.now()) {
        if (this.status !== 'running') return { status: 'inactive' };
        const normalized = validateScanValue(result.value, result.format);
        const source = result.source ?? 'camera';

        if (source === 'camera' && this.dedupeWindowMs > 0) {
            const identity = normalized.format + '\u0000' + normalized.value;
            const previous = this.recentCameraValues.get(identity);
            if (previous !== undefined && now >= previous && now - previous < this.dedupeWindowMs) {
                return { status: 'duplicate-frame' };
            }
            this.recentCameraValues.set(identity, now);
            if (this.recentCameraValues.size > 256) {
                for (const [key, timestamp] of this.recentCameraValues) {
                    if (now - timestamp > this.dedupeWindowMs * 2) {
                        this.recentCameraValues.delete(key);
                    }
                }
            }
        }

        const matchedProduct = match?.status === 'matched'
            ? match.product ?? match
            : null;
        const lineStatus = matchedProduct
            ? 'matched'
            : match && match.status !== 'unknown'
              ? 'error'
              : 'unknown';
        const identity = matchedProduct
            ? 'product:' + matchedProduct.id
            : 'unknown:' + normalized.value;
        const existing = this.lines.find((line) => line.identity === identity);

        if (existing && this.duplicatePolicy === 'ignore') {
            return { status: 'duplicate-ignored', line: cloneLine(existing) };
        }
        if (!existing && this.lines.length >= this.maxEntries) {
            return { status: 'queue-limit' };
        }

        this.snapshot();
        this.sequence += 1;
        this.scannedCount += 1;
        if (existing && this.duplicatePolicy === 'increment') {
            existing.quantity = String(Number(existing.quantity) + 1);
            existing.lastScannedAt = now;
            existing.lastBarcode = normalized.value;
            if (matchedProduct?.remaining_quantity !== undefined) {
                existing.remainingQuantity = matchedProduct.remaining_quantity;
            }
            existing.scannedValues ??= [existing.barcode];
            if (!existing.scannedValues.includes(normalized.value)) {
                existing.scannedValues.push(normalized.value);
            }
            existing.scannedCodes ??= [
                { value: existing.barcode, format: existing.format ?? null },
            ];
            if (!existing.scannedCodes.some((item) => item.value === normalized.value)) {
                existing.scannedCodes.push({
                    value: normalized.value,
                    format: normalized.format,
                });
            }
            return { status: 'incremented', line: cloneLine(existing) };
        }

        const line = {
            id: 'scan-' + this.sequence,
            identity: this.duplicatePolicy === 'separate'
                ? identity + ':' + this.sequence
                : identity,
            productId: matchedProduct ? String(matchedProduct.id) : null,
            sku: matchedProduct?.sku ?? null,
            name: matchedProduct?.name ?? null,
            barcode: normalized.value,
            lastBarcode: normalized.value,
            scannedValues: [normalized.value],
            scannedCodes: [{ value: normalized.value, format: normalized.format }],
            remainingQuantity: matchedProduct?.remaining_quantity ?? null,
            format: normalized.format,
            source,
            status: lineStatus,
            error: lineStatus === 'error'
                ? match?.message ?? match?.status ?? 'Product could not be resolved.'
                : null,
            quantity: '1',
            firstScannedAt: now,
            lastScannedAt: now,
        };
        this.lines.push(line);
        return {
            status: lineStatus === 'matched' ? 'added' : lineStatus,
            line: cloneLine(line),
        };
    }

    setQuantity(lineId, quantity) {
        const numeric = Number(quantity);
        if (!Number.isFinite(numeric) || numeric <= 0 || numeric > 1000000000) {
            throw new RangeError('Quantity must be a positive finite number.');
        }
        if (!/^\d+(?:\.\d{1,4})?$/u.test(String(quantity))) {
            throw new RangeError('Quantity supports at most four decimal places.');
        }
        const line = this.lines.find((item) => item.id === lineId);
        if (!line) return false;
        this.snapshot();
        line.quantity = String(quantity);
        return true;
    }

    remove(lineId) {
        const index = this.lines.findIndex((line) => line.id === lineId);
        if (index < 0) return false;
        this.snapshot();
        this.lines.splice(index, 1);
        return true;
    }

    removeMany(lineIds) {
        const selected = new Set(lineIds);
        const next = this.lines.filter((line) => selected.has(line.id));
        if (next.length === 0) return 0;
        this.snapshot();
        this.lines = this.lines.filter((line) => !selected.has(line.id));
        return next.length;
    }

    undo() {
        const previous = this.history.pop();
        if (!previous) return false;
        this.lines = previous.lines.map(cloneLine);
        this.scannedCount = previous.scannedCount;
        this.sequence = previous.sequence;
        return true;
    }

    pause() {
        if (this.status !== 'running') return false;
        this.status = 'paused';
        return true;
    }

    resume() {
        if (this.status !== 'paused') return false;
        this.status = 'running';
        this.recentCameraValues.clear();
        return true;
    }

    cancel() {
        if (this.status === 'completed' || this.status === 'cancelled') return false;
        this.status = 'cancelled';
        this.lines = [];
        this.scannedCount = 0;
        this.history = [];
        this.recentCameraValues.clear();
        return true;
    }

    complete() {
        if (this.status !== 'running' && this.status !== 'paused') return null;
        const result = this.queue;
        this.status = 'completed';
        this.recentCameraValues.clear();
        this.history = [];
        return result;
    }
}
/**
 * Keyboard-wedge scanner adapter for USB and Bluetooth readers that emulate
 * a keyboard. It is intentionally attached only to a dedicated scanner input.
 */
export class KeyboardWedgeAdapter {
    constructor({
        minLength = 1,
        maxLength = MAX_SCAN_LENGTH,
        maxInterKeyDelayMs = 100,
        terminators = ['Enter', 'Tab'],
    } = {}) {
        this.minLength = Math.max(1, Number(minLength) || 1);
        this.maxLength = Math.max(this.minLength, Math.min(Number(maxLength) || MAX_SCAN_LENGTH, MAX_SCAN_LENGTH));
        this.maxInterKeyDelayMs = Math.max(20, Number(maxInterKeyDelayMs) || 100);
        this.terminators = new Set(terminators);
        this.buffer = '';
        this.lastKeyAt = 0;
    }

    reset() {
        this.buffer = '';
        this.lastKeyAt = 0;
    }

    push(key, timestamp = Date.now(), modifiers = {}) {
        const blocked = Boolean(
            modifiers.ctrlKey || modifiers.metaKey || modifiers.altKey ||
            modifiers.isComposing
        );

        if (blocked) {
            this.reset();
            return { handled: false, buffer: '', scan: null };
        }

        if (key === 'Escape') {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        if (this.terminators.has(key)) {
            const scan = this.buffer.length >= this.minLength ? this.buffer : null;
            this.reset();
            return { handled: true, buffer: '', scan };
        }

        if (key === 'Backspace' || key === 'Delete') {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        if (typeof key !== 'string' || key.length !== 1) {
            return { handled: false, buffer: this.buffer, scan: null };
        }

        if (
            this.lastKeyAt > 0 &&
            (timestamp < this.lastKeyAt || timestamp - this.lastKeyAt > this.maxInterKeyDelayMs)
        ) {
            this.buffer = '';
        }

        this.lastKeyAt = timestamp;
        this.buffer += key;

        if (this.buffer.length > this.maxLength) {
            this.reset();
            return { handled: true, buffer: '', scan: null, overflow: true };
        }

        return { handled: true, buffer: this.buffer, scan: null };
    }
}

