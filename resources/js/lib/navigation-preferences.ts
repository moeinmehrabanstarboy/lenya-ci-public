export type NavigationShortcutPreferences = {
    pinned: string[];
    recent: string[];
    usage: Record<string, number>;
};

export const DEFAULT_NAVIGATION_PREFERENCES: NavigationShortcutPreferences = {
    pinned: [],
    recent: [],
    usage: {},
};

function isInternalShortcutPath(href: string): boolean {
    return (
        href.length <= 256 &&
        /^\/[A-Za-z0-9_~-]+(?:\/[A-Za-z0-9_~-]+)*$/.test(href) &&
        !href.startsWith('//') &&
        !href.split('/').some((segment) => segment === '.' || segment === '..')
    );
}

function csrfHeaders(): HeadersInit | null {
    if (typeof document === 'undefined') return null;

    const token = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    if (!token) return null;

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': token,
        'X-Requested-With': 'XMLHttpRequest',
    };
}

export async function setNavigationShortcutPinned(
    href: string,
    pinned: boolean,
): Promise<boolean> {
    if (!isInternalShortcutPath(href)) return false;

    const headers = csrfHeaders();
    if (!headers) return false;

    try {
        const response = await fetch('/settings/preferences/navigation-pin', {
            method: 'PATCH',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify({ href, pinned }),
        });

        return response.ok;
    } catch {
        return false;
    }
}

export function recordNavigationShortcutUse(href: string): void {
    if (!isInternalShortcutPath(href)) return;

    const headers = csrfHeaders();
    if (!headers) return;

    void fetch('/settings/preferences/navigation-use', {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers,
        body: JSON.stringify({ href }),
    }).catch(() => undefined);
}
