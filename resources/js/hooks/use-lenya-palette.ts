import { useSyncExternalStore } from 'react';

export const LENYA_PALETTES = [
    'default',
    'orange',
    'blue',
    'green',
    'red',
] as const;

export type LenyaPalette = (typeof LENYA_PALETTES)[number];

const STORAGE_KEY = 'lenya-palette';
const COOKIE_MAX_AGE = 60 * 60 * 24 * 365;
const listeners = new Set<() => void>();

let currentPalette: LenyaPalette = 'default';
let initialized = false;

function isPalette(value: string | null): value is LenyaPalette {
    return value !== null && LENYA_PALETTES.includes(value as LenyaPalette);
}

function readServerPalette(): LenyaPalette | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const pageElement = document.querySelector<HTMLElement>('[data-page]');
    const pageData = pageElement?.getAttribute('data-page');

    if (!pageData) {
        return null;
    }

    try {
        const page = JSON.parse(pageData) as {
            props?: { uxPreferences?: { palette?: unknown } };
        };
        const palette = page.props?.uxPreferences?.palette;

        return typeof palette === 'string' && isPalette(palette)
            ? palette
            : null;
    } catch {
        return null;
    }
}

function readStoredPalette(): LenyaPalette {
    if (typeof window === 'undefined') {
        return 'default';
    }

    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);

        return isPalette(stored) ? stored : 'default';
    } catch {
        return 'default';
    }
}

function applyPalette(palette: LenyaPalette): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.lenyaPalette = palette;
}

function persistPalette(palette: LenyaPalette): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(STORAGE_KEY, palette);
    } catch {
        // Keep the current-session preference even when storage is unavailable.
    }

    try {
        const secure = window.location.protocol === 'https:' ? ';Secure' : '';
        document.cookie = `lenya-palette=${palette};path=/;max-age=${COOKIE_MAX_AGE};SameSite=Lax${secure}`;
    } catch {
        // Cookie persistence is optional; the UI remains usable without it.
    }
}

function notify(): void {
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

function getSnapshot(): LenyaPalette {
    return currentPalette;
}

function getServerSnapshot(): LenyaPalette {
    return 'default';
}

/**
 * Apply the persisted accent palette before the authenticated workspace renders.
 * The palette is separate from light/dark appearance and never replaces it.
 */
export function initializeLenyaPalette(): void {
    if (initialized || typeof window === 'undefined') {
        return;
    }

    initialized = true;
    currentPalette = readServerPalette() ?? readStoredPalette();
    applyPalette(currentPalette);
    persistPalette(currentPalette);

    window.addEventListener('storage', (event) => {
        if (event.key !== STORAGE_KEY) {
            return;
        }

        const nextPalette = isPalette(event.newValue)
            ? event.newValue
            : 'default';

        if (nextPalette === currentPalette) {
            return;
        }

        currentPalette = nextPalette;
        applyPalette(currentPalette);
        notify();
    });
}

async function persistPaletteForAccount(
    palette: LenyaPalette,
): Promise<boolean> {
    if (typeof window === 'undefined') {
        return false;
    }

    const csrfToken = document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.getAttribute('content');

    if (!csrfToken) {
        return false;
    }

    try {
        const response = await window.fetch('/settings/preferences/palette', {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ palette }),
        });

        return response.ok;
    } catch {
        return false;
    }
}

export function useLenyaPalette(): {
    readonly palette: LenyaPalette;
    readonly updatePalette: (palette: LenyaPalette) => Promise<boolean>;
} {
    const palette = useSyncExternalStore(
        subscribe,
        getSnapshot,
        getServerSnapshot,
    );

    const updatePalette = async (
        nextPalette: LenyaPalette,
    ): Promise<boolean> => {
        if (!LENYA_PALETTES.includes(nextPalette)) {
            return false;
        }

        currentPalette = nextPalette;
        applyPalette(nextPalette);
        persistPalette(nextPalette);
        notify();

        return persistPaletteForAccount(nextPalette);
    };

    return { palette, updatePalette } as const;
}
