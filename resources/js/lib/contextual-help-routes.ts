export type GuideId =
    | 'dashboard'
    | 'appearance'
    | 'assistant'
    | 'account'
    | 'finance'
    | 'gaming'
    | 'hospitality'
    | 'manufacturing'
    | 'operations'
    | 'procurement'
    | 'cash-register'
    | 'purchasing'
    | 'pos'
    | 'restaurant'
    | 'store'
    | 'workspace'
    | 'admin'
    | 'general'
    | 'notifications'
    | 'announcements';

export function normalizeContextualHelpPath(url: string): string {
    return url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';
}

function isPathWithin(path: string, base: string): boolean {
    return path === base || path.startsWith(base + '/');
}

export function resolveContextualHelpGuide(url: string): GuideId {
    const path = normalizeContextualHelpPath(url);

    if (isPathWithin(path, '/dashboard')) {
        return 'dashboard';
    }

    if (isPathWithin(path, '/settings/appearance')) {
        return 'appearance';
    }

    if (/^\/settings\/notifications(?:\/|$)/.test(path)) {
        return 'notifications';
    }

    if (/^\/announcements(?:\/|$)/.test(path)) {
        return 'announcements';
    }

    if (
        /^\/settings\/(?:profile|avatar|privacy|security|password|sessions)(?:\/|$)/.test(
            path,
        ) ||
        isPathWithin(path, '/personal-account')
    ) {
        return 'account';
    }

    if (isPathWithin(path, '/ai') || isPathWithin(path, '/assistant')) {
        return 'assistant';
    }

    if (isPathWithin(path, '/personal-finance')) {
        return 'finance';
    }

    if (isPathWithin(path, '/admin')) {
        return 'admin';
    }

    if (/^\/workspaces\/[^/]+\/manufacturing(?:\/|$)/.test(path)) {
        return 'manufacturing';
    }

    if (/^\/workspaces\/[^/]+\/operations\/purchasing$/.test(path)) {
        return 'purchasing';
    }

    if (/^\/workspaces\/[^/]+\/operations\/pos$/.test(path)) {
        return 'pos';
    }

    if (/^\/workspaces\/[^/]+\/operations\/cash-register$/.test(path)) {
        return 'cash-register';
    }

    if (/^\/workspaces\/[^/]+\/operations\/procurement$/.test(path)) {
        return 'procurement';
    }

    if (/^\/workspaces\/[^/]+\/operations(?:\/|$)/.test(path)) {
        return 'operations';
    }

    if (/^\/workspaces\/[^/]+\/store(?:\/|$)/.test(path)) {
        return 'store';
    }

    if (
        /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant(?:\/(?:menu|floor|billing|orders|reservations|reports))?$/.test(
            path,
        )
    ) {
        return 'restaurant';
    }

    if (
        /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality(?:\/(?:reservations(?:\/new)?|folio|housekeeping|reports|check-in|rates|rooms|room-types))?$/.test(
            path,
        )
    ) {
        return 'hospitality';
    }

    if (
        /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming(?:\/(?:tariffs|stations|sessions|reservations|waitlist|reports))?$/.test(
            path,
        )
    ) {
        return 'gaming';
    }

    const workspacePrefixes = [
        '/tenant',
        '/workspace',
        '/workspaces',
        '/branches',
        '/organizations',
        '/invitations',
        '/workspace-ownership-transfers',
        '/projects',
    ];

    if (workspacePrefixes.some((prefix) => isPathWithin(path, prefix))) {
        return 'workspace';
    }

    return 'general';
}

export function resolveContextualHelpAccountSpotlightTargets(
    url: string,
): string[] {
    const path = normalizeContextualHelpPath(url);

    if (isPathWithin(path, '/settings/security')) {
        return [
            'account-security-password',
            'account-security-sessions',
            'account-security-methods',
        ];
    }

    if (isPathWithin(path, '/settings/privacy')) {
        return [
            'account-privacy-consent',
            'account-privacy-export',
            'account-privacy-account-links',
        ];
    }

    return [
        'account-profile-form',
        'account-profile-fields',
        'account-profile-save',
    ];
}
