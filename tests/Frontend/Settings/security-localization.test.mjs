import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');

const security = {
    page: read('../../../resources/js/pages/settings/security.tsx'),
    deleteUser: read('../../../resources/js/components/delete-user.tsx'),
    twoFactor: read('../../../resources/js/components/manage-two-factor.tsx'),
    recovery: read(
        '../../../resources/js/components/two-factor-recovery-codes.tsx',
    ),
    setup: read('../../../resources/js/components/two-factor-setup-modal.tsx'),
    passkeys: read('../../../resources/js/components/manage-passkeys.tsx'),
    passkeyItem: read('../../../resources/js/components/passkey-item.tsx'),
    passkeyRegister: read(
        '../../../resources/js/components/passkey-register.tsx',
    ),
    alert: read('../../../resources/js/components/alert-error.tsx'),
};
const locale = read('../../../resources/js/lib/locale.ts');
const allSecuritySource = Object.values(security).join('\n');
const securityKeys = [
    ...new Set(
        [
            ...allSecuritySource.matchAll(
                /['"](security\.[A-Za-z0-9_.]+)['"]/g,
            ),
        ].map((match) => match[1]),
    ),
    'common.error.title',
];

void test('security settings use the selected locale and preserve LTR credential fields', () => {
    assert.match(security.page, /normalizeLocale\(usePage/);
    assert.match(security.page, /localeDirection\(locale\)/);
    assert.match(security.page, /dir=\{direction\}/);
    assert.match(
        security.page,
        /formatLocaleDateTime\(\s*session\.lastActiveAt,\s*locale,?\s*\)/,
    );
    assert.match(security.page, /passwordForm\.put\('\/settings\/password'/);
    assert.match(
        security.page,
        /dir="ltr"[\s\S]{0,100}autoComplete="current-password"/,
    );
    assert.match(
        security.page,
        /dir="ltr"[\s\S]{0,100}autoComplete="new-password"/,
    );
    assert.match(security.page, /onError:\s*\(\)\s*=>\s*\{\s*form\.reset\(\)/);
    assert.match(
        security.page,
        /onError:\s*\(errors\)\s*=>\s*\{\s*passwordForm\.reset\(\)/,
    );
    assert.match(security.page, /title: 'security\.page\.title'/);
});

void test('security password controls use compact, consistent input dimensions', () => {
    assert.match(security.page, /max-w-md/);
    assert.match(security.page, /h-10 min-h-10 w-full text-sm/);
});

void test('session revocation and global sign-out keep password-protected DELETE routes', () => {
    assert.match(security.page, /\/settings\/sessions/);
    assert.match(security.page, /session\.reference/);
    assert.match(security.page, /CurrentPasswordConfirmationForm/);
    assert.match(security.page, /session\.reference/);
    assert.match(security.page, /form\.delete\(action/);
    assert.match(security.page, /name="current_password"/);
    assert.match(security.page, /form\.data\.current_password/);
    assert.match(security.page, /props\.sessionManagementAvailable/);
    assert.match(security.page, /props\.activeSessions\.length/);
});

void test('account deletion remains permission-gated, password-confirmed, and destructive', () => {
    assert.match(security.deleteUser, /canDeleteAccount \?/);
    assert.match(
        security.deleteUser,
        /deleteForm\.delete\('\/settings\/profile'/,
    );
    assert.match(security.deleteUser, /PasswordInput/);
    assert.match(security.deleteUser, /errors\.password/);
    assert.match(security.deleteUser, /accountError/);
    assert.match(security.deleteUser, /message=\{accountError\}/);
    assert.match(security.deleteUser, /confirm-delete-user-button/);
    assert.match(security.deleteUser, /security\.delete\.warningDescription/);
    assert.match(security.deleteUser, /security\.delete\.blocked\.description/);
});

void test('two-factor settings preserve enable, disable, confirmation and recovery flows', () => {
    assert.match(security.twoFactor, /disable\.form\(\)/);
    assert.match(security.twoFactor, /enable\.form\(\)/);
    assert.match(security.twoFactor, /canManageTwoFactor/);
    assert.match(security.twoFactor, /TwoFactorSetupModal/);
    assert.match(security.recovery, /regenerateRecoveryCodes\.form\(\)/);
    assert.match(security.recovery, /aria-expanded=\{codesAreVisible\}/);
    assert.match(security.recovery, /aria-hidden=\{!codesAreVisible\}/);
    assert.match(security.setup, /confirm\.form\(\)/);
    assert.match(security.setup, /OTP_MAX_LENGTH/);
    assert.match(security.setup, /dir="ltr"/);
    assert.match(security.setup, /dir=\{direction\}/);
    assert.match(security.setup, /security\.twoFactor\.modal\.next/);
});

void test('passkey UI keeps server-backed registration and deletion actions intact', () => {
    assert.match(security.passkeys, /router\.delete\(destroy\.url\(id\)/);
    assert.match(security.passkeys, /props\.canManagePasskeys/);
    assert.match(security.passkeys, /PasskeyRegistration/);
    assert.match(security.passkeyItem, /onDelete\(passkey\.id/);
    assert.match(security.passkeyItem, /passkey\.name/);
    assert.match(security.passkeyRegister, /usePasskeyRegister\(/);
    assert.match(security.passkeyRegister, /await register\(name\)/);
    assert.match(
        security.passkeyRegister,
        /translate\(locale, 'security\.passkeys/,
    );
    assert.match(security.alert, /translate\(locale, 'common\.error\.title'\)/);
});

void test('security components contain no hard-coded Persian interface copy', () => {
    for (const [name, source] of Object.entries(security)) {
        assert.doesNotMatch(
            source,
            /[\u0600-\u06FF]/,
            name + ' has hard-coded Persian copy',
        );
    }
});

void test('security interface keys exist in every supported locale', () => {
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of securityKeys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});
