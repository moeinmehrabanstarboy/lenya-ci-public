import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';

import { initializeTheme } from '@/hooks/use-appearance';
import SettingsLayout from '@/layouts/settings/layout';
import Appearance from '@/pages/settings/appearance';
import AvatarSettings from '@/pages/settings/avatar';
import Profile from '@/pages/settings/profile';
import Security from '@/pages/settings/security';
import NotificationSettings from '@/pages/settings/notifications';

import '/resources/css/app.css';

initializeTheme();

const query = new URLSearchParams(window.location.search);
const fixturePageByPath: Record<string, string> = {
    '/settings/profile': 'profile',
    '/settings/appearance': 'appearance',
    '/settings/security': 'security',
    '/settings/avatar': 'avatar',
    '/settings/notifications': 'notifications',
};

const selectedPage =
    query.get('page') ??
    fixturePageByPath[window.location.pathname] ??
    'profile';
const canDeleteAccount = query.get('deleteAccount') === 'true';

const demoRecoveryCodes = [
    'DEMO-RECOVERY-01',
    'DEMO-RECOVERY-02',
    'DEMO-RECOVERY-03',
    'DEMO-RECOVERY-04',
];

function RecoveryCodesFixture() {
    return (
        <section dir="rtl" className="space-y-6">
            <h1 className="text-xl font-semibold">آزمون کدهای بازیابی</h1>
            <TwoFactorRecoveryCodes
                recoveryCodesList={demoRecoveryCodes}
                fetchRecoveryCodes={async () => undefined}
                errors={[]}
            />
        </section>
    );
}

function TwoFactorSetupFixture() {
    return (
        <TwoFactorSetupModal
            isOpen
            onClose={() => undefined}
            requiresConfirmation
            twoFactorEnabled={false}
            qrCodeSvg={
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" role="img" aria-label="کد QR آزمایشی"><rect width="64" height="64" fill="#ffffff"/><path d="M4 4h20v20H4zM40 4h20v20H40zM4 40h20v20H4zM32 32h8v8h-8zM48 40h8v8h-8z" fill="#111111"/></svg>'
            }
            manualSetupKey="DEMO-ONLY-2FA-SETUP-KEY"
            clearSetupData={() => undefined}
            fetchSetupData={async () => undefined}
            errors={[]}
        />
    );
}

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
    avatar: {
        component: 'settings/avatar',
        url: '/settings/avatar',
        page: AvatarSettings,
    },
    notifications: { component: 'settings/notifications', url: '/settings/notifications', page: NotificationSettings },
    'two-factor-recovery': {
        component: 'settings/two-factor-recovery-fixture',
        url: '/settings/security',
        page: RecoveryCodesFixture,
    },
    'two-factor-setup': {
        component: 'settings/two-factor-setup-fixture',
        url: '/settings/security',
        page: TwoFactorSetupFixture,
    },
};

const selected = pageDefinitions[selectedPage as keyof typeof pageDefinitions];

if (!selected) {
    throw new Error(
        'Unsupported Settings browser fixture page: ' + selectedPage,
    );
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
    notificationPreferences: { product: true, workspace: true, billing: true },
    auth: {
        user: {
            ...user,
            flame_avatar_figure: 'sprout',
        },
    },
    selectedAvatar: 'sprout',
    currentXp: 300,
    avatarOptions: [
        {
            key: 'keeper',
            name: 'نگهبان',
            description: 'فرمی آرام با سر کوچک و بدنه‌ای پهن.',
            requiredXp: 300,
            unlocked: true,
        },
        {
            key: 'visitor',
            name: 'همراه',
            description: 'چهره‌ای نرم و متعادل برای گفت‌وگو.',
            requiredXp: 300,
            unlocked: true,
        },
        {
            key: 'sprout',
            name: 'جوانه',
            description: 'شخصیتی دوستانه با چهره‌ای برجسته‌تر.',
            requiredXp: 100,
            unlocked: true,
        },
        {
            key: 'sentinel',
            name: 'دیده‌بان',
            description: 'ساختاری هندسی و استوار.',
            requiredXp: 700,
            unlocked: false,
        },
        {
            key: 'lantern',
            name: 'فانوس',
            description: 'چهره‌ای جمع‌وجور با فرم ستونی.',
            requiredXp: 700,
            unlocked: false,
        },
        {
            key: 'flame',
            name: 'شعله',
            description: 'شخصیت آشنای شعله با فرم پویا.',
            requiredXp: 0,
            unlocked: true,
        },
        {
            key: 'warden',
            name: 'پاسدار',
            description: 'فرمی گنبدی با حضوری محکم.',
            requiredXp: 1400,
            unlocked: false,
        },
    ],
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
