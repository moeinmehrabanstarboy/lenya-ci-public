import { router } from '@inertiajs/react';

type PlatformModule =
    | 'dashboard'
    | 'subscriptions'
    | 'growth'
    | 'personal-finance'
    | 'workspace'
    | 'projects'
    | 'store'
    | 'operations'
    | 'manufacturing'
    | 'restaurant'
    | 'hospitality'
    | 'gaming'
    | 'payroll'
    | 'reports'
    | 'settings'
    | 'members'
    | 'integrations'
    | 'flame'
    | 'experience';

type PlatformEventName = 'module.viewed' | 'feature.used';

type InertiaPageSnapshot = {
    component: string;
    props: {
        auth?: { user?: { id?: number | string | null } | null };
        intelligenceAnalyticsEnabled?: boolean;
    };
};

const MODULE_PREFIXES: ReadonlyArray<readonly [string, PlatformModule]> = [
    ['verticals/personal-finance/', 'personal-finance'],
    ['verticals/gaming/', 'gaming'],
    ['verticals/hospitality/', 'hospitality'],
    ['verticals/restaurant/', 'restaurant'],
    ['verticals/store/', 'store'],
    ['personal-finance/', 'personal-finance'],
    ['workspaces/manufacturing/', 'manufacturing'],
    ['workspaces/restaurant/', 'restaurant'],
    ['workspaces/hospitality/', 'hospitality'],
    ['workspaces/gaming/', 'gaming'],
    ['workspaces/store/', 'store'],
    ['workspaces/operations/', 'operations'],
    ['workspaces/projects/', 'projects'],
    ['plans/', 'subscriptions'],
    ['subscriptions/', 'subscriptions'],
    ['reports/', 'reports'],
    ['settings/', 'settings'],
    ['growth/', 'growth'],
    ['members/', 'members'],
    ['integrations/', 'integrations'],
    ['flame/', 'flame'],
    ['workspace/', 'workspace'],
];

let analyticsEnabled = false;
let currentModule: PlatformModule | null = null;
let initialized = false;

export function resolvePlatformIntelligenceModule(
    component: string,
): PlatformModule | null {
    const name = component.trim().toLowerCase().replace(/^\/+/, '');

    if (name === 'dashboard' || name.startsWith('dashboard/')) {
        return 'dashboard';
    }

    // Platform administration is not customer-product behavior.
    if (
        name.startsWith('admin/') ||
        name.startsWith('auth/') ||
        name.startsWith('articles/')
    ) {
        return null;
    }

    for (const [prefix, module] of MODULE_PREFIXES) {
        if (name.startsWith(prefix)) {
            return module;
        }
    }

    if (name.startsWith('workspaces/')) {
        return 'workspace';
    }

    return null;
}

function postEvent(
    eventName: PlatformEventName,
    module: PlatformModule,
    feature?: string,
): void {
    if (
        !analyticsEnabled ||
        typeof document === 'undefined' ||
        typeof fetch !== 'function'
    ) {
        return;
    }

    const csrfToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;
    const eventUuid = globalThis.crypto?.randomUUID?.();

    if (!csrfToken || !eventUuid) {
        return;
    }

    const payload: {
        event_uuid: string;
        event_name: PlatformEventName;
        module: PlatformModule;
        feature?: string;
    } = {
        event_uuid: eventUuid,
        event_name: eventName,
        module,
    };

    if (feature) {
        payload.feature = feature;
    }

    void fetch('/intelligence/events', {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(payload),
    }).catch(() => undefined);
}

/**
 * Record a deliberately annotated product interaction.
 * Callers supply only a stable module and feature key, never free-form labels.
 */
export function recordPlatformFeatureUse(
    module: PlatformModule,
    feature: string,
): void {
    if (!/^[a-z][a-z0-9._-]{0,79}$/.test(feature)) {
        return;
    }

    postEvent('feature.used', module, feature);
}

function applyPageSnapshot(page: InertiaPageSnapshot): void {
    analyticsEnabled =
        page.props.intelligenceAnalyticsEnabled === true &&
        page.props.auth?.user !== null &&
        page.props.auth?.user !== undefined;

    currentModule = analyticsEnabled
        ? resolvePlatformIntelligenceModule(page.component)
        : null;

    if (currentModule !== null) {
        postEvent('module.viewed', currentModule);
    }
}

export function initializePlatformIntelligenceTracking(): void {
    if (initialized || typeof document === 'undefined') {
        return;
    }

    initialized = true;

    const root = document.querySelector<HTMLElement>('[data-page]');
    const initialPage = root?.getAttribute('data-page');

    if (initialPage) {
        try {
            applyPageSnapshot(JSON.parse(initialPage) as InertiaPageSnapshot);
        } catch {
            // Invalid or unavailable bootstrap data must never block the application.
        }
    }

    router.on('navigate', (event) => {
        applyPageSnapshot(event.detail.page as unknown as InertiaPageSnapshot);
    });

    document.addEventListener(
        'click',
        (event) => {
            if (
                !analyticsEnabled ||
                currentModule === null ||
                !(event.target instanceof Element)
            ) {
                return;
            }

            const target = event.target.closest<HTMLElement>(
                '[data-intelligence-feature]',
            );
            const feature = target?.dataset.intelligenceFeature;

            if (feature) {
                recordPlatformFeatureUse(currentModule, feature);
            }
        },
        true,
    );
}
