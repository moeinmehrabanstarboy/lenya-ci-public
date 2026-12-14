import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import { initializeTheme } from '@/hooks/use-appearance';
import SettingsLayout from '@/layouts/settings/layout';
import Appearance from '@/pages/settings/appearance';
import Profile from '@/pages/settings/profile';
import Security from '@/pages/settings/security';

import '/resources/css/app.css';

initializeTheme();

const query = new URLSearchParams(window.location.search);
const selectedPage = query.get('page') ?? 'profile';
const canDeleteAccount = query.get('deleteAccount') === 'true';

const pageDefinitions = {
    profile: {
        component: 'settings/profile',
        url: '/settings/profile',
        page: Profile,
    },
    appearance: {
        component: 'settings/appearance',
        url: '/settings/appearance',
        page: Appearance,
    },
    security: {
        component: 'settings/security',
        url: '/settings/security',
        page: Security,
    },
};

const selected = pageDefinitions[selectedPage as keyof typeof pageDefinitions];

if (!selected) {
    throw new Error('Unsupported Settings browser fixture page: ' + selectedPage);
}

const user = {
    id: 501,
    name: 'کاربر آزمایشی',
    email: 'settings-fixture@example.test',
    email_verified_at: '2026-12-01T10:00:00.000000Z',
    created_at: '2026-01-01T10:00:00.000000Z',
    updated_at: '2026-12-01T10:00:00.000000Z',
};

const pageProps = {
    auth: { user },
    errors: {},
    sidebarOpen: true,
    mustVerifyEmail: false,
    status: null,
    canDeleteAccount,
    passwordRules:
        'minlength: 12; required: lower; required: upper; required: digit;',
    sessionManagementAvailable: true,
    activeSessions: [
        {
            reference: 'fixture-current-session',
            isCurrent: true,
            ipAddress: '192.0.2.10',
            userAgent: 'مرورگر فعلی آزمایشی',
            lastActiveAt: '2026-12-14T09:30:00.000000Z',
        },
        {
            reference: 'fixture-remote-session',
            isCurrent: false,
            ipAddress: '192.0.2.11',
            userAgent: 'مرورگر دوم آزمایشی',
            lastActiveAt: '2026-12-13T16:45:00.000000Z',
        },
    ],
    canManagePasskeys: true,
    passkeys: [
        {
            id: 441,
            name: 'کلید آزمایشی',
            authenticator: 'platform',
            created_at_diff: 'امروز',
            last_used_at_diff: 'چند دقیقه پیش',
        },
    ],
    canManageTwoFactor: true,
    requiresConfirmation: true,
    twoFactorEnabled: false,
};

const page = {
    component: selected.component,
    props: pageProps,
    url: selected.url,
    version: null,
};

const root = document.getElementById('app');

if (!root) {
    throw new Error('The Settings browser fixture root element is missing.');
}

void createInertiaApp({
    page,
    layout: () => SettingsLayout,
    resolve: async (name) => {
        if (name === selected.component) {
            return selected.page;
        }

        throw new Error('Unexpected Settings fixture page: ' + name);
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <main
                id="settings-browser-main"
                className="min-w-0 overflow-x-clip px-4 py-6 sm:px-6 lg:px-8"
            >
                <App {...props} />
            </main>,
        );
    },
});
