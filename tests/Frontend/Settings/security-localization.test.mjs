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
    passkeys: read('../../../resources/js/components/manage-passkeys.tsx'),
    passkeyItem: read('../../../resources/js/components/passkey-item.tsx'),
    passkeyRegister: read(
        '../../../resources/js/components/passkey-register.tsx',
    ),
    recovery: read(
        '../../../resources/js/components/two-factor-recovery-codes.tsx',
    ),
    setup: read('../../../resources/js/components/two-factor-setup-modal.tsx'),
};

void test('security settings are Persian RTL while password and session identifiers remain LTR', () => {
    assert.match(security.page, /dir="rtl"/);
    assert.ok(security.page.includes('تنظیمات امنیت'));
    assert.ok(security.page.includes('تغییر رمز عبور'));
    assert.ok(security.page.includes('نشست‌های فعال'));
    assert.ok(security.page.includes('خروج از همه دستگاه‌ها'));
    assert.match(security.page, /SecurityController\.update\.form\(\)/);
    assert.match(
        security.page,
        /dir="ltr"[\s\S]{0,80}autoComplete="current-password"/,
    );
    assert.match(
        security.page,
        /dir="ltr"[\s\S]{0,80}autoComplete="new-password"/,
    );
    assert.match(security.page, /resetOnError=\{/);
});

void test('session revocation and global sign-out preserve password-protected DELETE routes', () => {
    assert.ok(security.page.includes('/settings/sessions/'));
    assert.match(security.page, /session\.reference/);
    assert.match(security.page, /action="\/settings\/sessions"/);
    assert.match(security.page, /method="delete"/);
    assert.match(security.page, /errors\.current_password/);
    assert.match(security.page, /props\.sessionManagementAvailable/);
    assert.match(security.page, /props\.activeSessions\.length/);
    assert.match(security.page, /formatPersianDateTime\(/);
});

void test('account deletion remains permission-gated and requires password confirmation', () => {
    assert.match(security.deleteUser, /canDeleteAccount \?/);
    assert.match(security.deleteUser, /ProfileController\.destroy\.form\(\)/);
    assert.match(security.deleteUser, /PasswordInput/);
    assert.match(security.deleteUser, /errors\.password/);
    assert.match(security.deleteUser, /errors\.account/);
    assert.match(security.deleteUser, /confirm-delete-user-button/);
    assert.ok(security.deleteUser.includes('این عملیات قابل بازگشت نیست'));
    assert.ok(
        security.deleteUser.includes(
            'تا زمانی که حساب شما به یک فضای کاری متصل است',
        ),
    );
});

void test('two-factor settings preserve enable, disable, confirmation and recovery-code flows', () => {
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
    assert.ok(security.twoFactor.includes('تأیید دومرحله‌ای'));
    assert.ok(security.recovery.includes('کدهای بازیابی'));
});

void test('passkey UI keeps server-backed registration and deletion actions intact', () => {
    assert.match(security.passkeys, /router\.delete\(destroy\.url\(id\)/);
    assert.match(security.passkeys, /props\.canManagePasskeys/);
    assert.match(security.passkeys, /PasskeyRegistration/);
    assert.match(security.passkeyItem, /onDelete\(passkey\.id/);
    assert.match(security.passkeyItem, /passkey\.name/);
    assert.match(security.passkeyRegister, /usePasskeyRegister\(/);
    assert.match(security.passkeyRegister, /await register\(name\)/);
    assert.ok(security.passkeys.includes('کلیدهای عبور'));
    assert.ok(security.passkeyRegister.includes('افزودن کلید عبور'));
    assert.ok(security.passkeyItem.includes('حذف کلید عبور'));
});
