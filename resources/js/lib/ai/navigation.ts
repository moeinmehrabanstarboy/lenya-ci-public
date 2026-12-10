import type { AiNavigationTarget } from '@/lib/ai/types';

type UnknownRecord = Record<string, unknown>;

function isRecord(value: unknown): value is UnknownRecord {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function asId(value: unknown): string | null {
    if (typeof value === 'string') {
        return value.trim() ? value : null;
    }

    return typeof value === 'number' && Number.isSafeInteger(value)
        ? String(value)
        : null;
}

function hasControlCharacter(value: string): boolean {
    for (let index = 0; index < value.length; index += 1) {
        const code = value.charCodeAt(index);

        if (code < 0x20 || code === 0x7f) {
            return true;
        }
    }

    return false;
}

/**
 * Only server-registered same-origin paths are rendered as citation links.
 * URLs supplied directly by a model or citation payload are never navigated.
 */
export function safeInternalHref(value: unknown): string | null {
    if (
        typeof value !== 'string' ||
        !value.startsWith('/') ||
        value.startsWith('//') ||
        value.includes('\\') ||
        hasControlCharacter(value)
    ) {
        return null;
    }

    try {
        const origin =
            typeof window === 'undefined'
                ? 'http://localhost'
                : window.location.origin;
        const parsed = new URL(value, origin);

        if (
            parsed.origin !== origin ||
            parsed.username ||
            parsed.password ||
            !parsed.pathname.startsWith('/')
        ) {
            return null;
        }

        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    } catch {
        return null;
    }
}

export function normalizeNavigationTargets(
    payload: unknown,
): AiNavigationTarget[] {
    const root = isRecord(payload) ? payload : {};
    const entries = Array.isArray(payload)
        ? payload
        : Array.isArray(root.targets)
          ? root.targets
          : Array.isArray(root.items)
            ? root.items
            : [];

    return entries.flatMap((entry): AiNavigationTarget[] => {
        if (!isRecord(entry)) {
            return [];
        }

        const id = asId(entry.id ?? entry.key);
        const label =
            typeof entry.label === 'string'
                ? entry.label
                : typeof entry.title === 'string'
                  ? entry.title
                  : '';
        const href = safeInternalHref(entry.href ?? entry.path ?? entry.url);

        if (!id || !label.trim() || !href) {
            return [];
        }

        return [{ id, label, href }];
    });
}
