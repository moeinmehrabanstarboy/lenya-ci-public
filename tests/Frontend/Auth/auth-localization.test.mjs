import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');

const authPages = {
    shell: read('../../../resources/js/layouts/auth/auth-simple-layout.tsx'),
    login: read('../../../resources/js/pages/auth/login.tsx'),
    register: read('../../../resources/js/pages/auth/register.tsx'),
    forgot: read('../../../resources/js/pages/auth/forgot-password.tsx'),
    reset: read('../../../resources/js/pages/auth/reset-password.tsx'),
    confirm: read('../../../resources/js/pages/auth/confirm-password.tsx'),
    twoFactor: read(
        '../../../resources/js/pages/auth/two-factor-challenge.tsx',
    ),
    verifyEmail: read('../../../resources/js/pages/auth/verify-email.tsx'),
    passwordInput: read('../../../resources/js/components/password-input.tsx'),
    locale: read('../../../resources/js/lib/locale.ts'),
    passkeyVerify: read('../../../resources/js/components/passkey-verify.tsx'),
};

void test('authentication shell declares Persian RTL and an accessible Lenya brand', () => {
    assert.ok(authPages.shell.includes('lang="fa"'));
    assert.ok(authPages.shell.includes('dir="rtl"'));
    assert.match(
        authPages.shell,
        /aria-label="Lenya — بازگشت به صفحه اصلی لنیا"/,
    );
    assert.match(authPages.shell, /aria-labelledby="lenya-auth-title"/);
    assert.match(authPages.shell, /id="lenya-auth-title"/);
});

void test('login copy is Persian while the existing Inertia form and passkey flow remain intact', () => {
    for (const copy of [
        'ایمیل',
        'رمز عبور',
        'مرا به خاطر بسپار',
        'ثبت‌نام',
        'ورود',
    ]) {
        assert.ok(
            authPages.login.includes(copy),
            `Missing login copy: ${copy}`,
        );
    }

    assert.match(authPages.login, /store\.form\(\)/);
    assert.match(authPages.login, /request\(\)/);
    assert.match(authPages.login, /register\(\)/);
    assert.match(authPages.login, /PasskeyVerify/);
    assert.match(authPages.login, /resetOnSuccess=\{\['password'\]\}/);
    assert.match(authPages.login, /data-test="login-button"/);
    assert.match(authPages.login, /dir="ltr"/);
});

void test('registration uses the shared authentication shell exactly once', () => {
    assert.match(authPages.register, /Register\.layout/);
    assert.match(authPages.register, /store\.form\(\)/);
    assert.doesNotMatch(authPages.register, /<AuthLayout/);
});

void test('password recovery and reset retain their server routes, payload and validation behavior', () => {
    assert.ok(authPages.forgot.includes('بازیابی رمز عبور'));
    assert.match(authPages.forgot, /email\.form\(\)/);
    assert.match(authPages.forgot, /request|login\(\)/);
    assert.match(authPages.forgot, /autoComplete="email"/);

    assert.ok(authPages.reset.includes('تعیین رمز عبور جدید'));
    assert.match(authPages.reset, /update\.form\(\)/);
    assert.match(
        authPages.reset,
        /transform=\{\(data\) => \(\{ \.\.\.data, token, email \}\)\}/,
    );
    assert.match(authPages.reset, /passwordRules/);
    assert.match(
        authPages.reset,
        /resetOnSuccess=\{\['password', 'password_confirmation'\]\}/,
    );
});

void test('password confirmation keeps passkey and password confirmation contracts', () => {
    assert.ok(authPages.confirm.includes('تأیید رمز عبور'));
    assert.match(authPages.confirm, /confirmOptions\(\)/);
    assert.match(authPages.confirm, /confirmStore\(\)/);
    assert.match(authPages.confirm, /store\.form\(\)/);
    assert.match(authPages.confirm, /PasskeyVerify/);
    assert.match(authPages.passkeyVerify, /onSuccess: \(response\)/);
});

void test('two-factor authentication keeps OTP and recovery-code switching behavior', () => {
    assert.ok(authPages.twoFactor.includes('کد تأیید'));
    assert.ok(authPages.twoFactor.includes('کد بازیابی'));
    assert.match(authPages.twoFactor, /store\.form\(\)/);
    assert.match(
        authPages.twoFactor,
        /setShowRecoveryInput\(!showRecoveryInput\)/,
    );
    assert.match(authPages.twoFactor, /setCode\(''\)/);
    assert.match(authPages.twoFactor, /aria-label="کد تأیید دومرحله‌ای"/);
    assert.match(authPages.twoFactor, /resetOnSuccess=\{!showRecoveryInput\}/);
});

void test('email verification keeps resend and logout actions inside the shared authentication shell', () => {
    assert.match(
        authPages.verifyEmail,
        /form\.post\('\/email\/verification-notification'\)/,
    );
    assert.match(authPages.verifyEmail, /logoutForm\.post\('\/logout'\)/);
    assert.match(authPages.verifyEmail, /role="status"/);
    assert.match(authPages.verifyEmail, /VerifyEmail\.layout/);
    assert.doesNotMatch(authPages.verifyEmail, /<main\b/);
});

void test('password visibility controls use locale-aware translated accessible names', () => {
    assert.match(authPages.passwordInput, /normalizeLocale\(/);
    assert.match(
        authPages.passwordInput,
        /translate\(locale, 'security\.password\.show'\)/,
    );
    assert.match(
        authPages.passwordInput,
        /translate\(locale, 'security\.password\.hide'\)/,
    );
    assert.match(authPages.passwordInput, /aria-label=\{/);
    assert.match(
        authPages.locale,
        /'security\.password\.show': 'نمایش رمز عبور'/,
    );
    assert.match(
        authPages.locale,
        /'security\.password\.hide': 'پنهان‌کردن رمز عبور'/,
    );
    assert.match(authPages.passwordInput, /aria-pressed=\{showPassword\}/);
    assert.doesNotMatch(authPages.passwordInput, /tabIndex=\{-1\}/);
    assert.match(authPages.passwordInput, /type="button"/);
});
