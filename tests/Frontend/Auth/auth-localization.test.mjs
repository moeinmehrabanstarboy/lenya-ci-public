import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');

const authPages = {
    shell: read('../../../resources/js/layouts/auth/auth-simple-layout.tsx'),
    meshBackground: read(
        '../../../resources/js/components/dashboard/mesh-gradient-background.tsx',
    ),
    inertiaMiddleware: read(
        '../../../app/Http/Middleware/HandleInertiaRequests.php',
    ),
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
    authStyles: read('../../../resources/css/auth-experience.css'),
    appStyles: read('../../../resources/css/app.css'),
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

void test('shared authentication shell uses the spacious dual-column Liquid Glass design', () => {
    for (const token of [
        'lenya-auth-shell--immersive',
        'lenya-auth-topbar',
        'lenya-auth-grid',
        'lenya-auth-showcase',
        'lenya-auth-visual',
        'lenya-auth-benefits',
        'aria-hidden="true"',
    ]) {
        assert.ok(
            authPages.shell.includes(token),
            `Missing authentication shell element: ${token}`,
        );
    }

    assert.match(authPages.appStyles, /@import '\.\/auth-experience\.css';/);
    assert.match(
        authPages.authStyles,
        /grid-template-columns:\s*minmax\(0, 0\.88fr\) minmax\(0, 1\.12fr\)/,
    );
    assert.match(authPages.authStyles, /@media \(max-width:\s*880px\)/);
    assert.match(authPages.authStyles, /@media \(max-width:\s*560px\)/);
    assert.match(authPages.authStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(authPages.authStyles, /:focus-visible/);
    assert.match(authPages.authStyles, /backdrop-filter:\s*blur/);
});

void test('login and registration preserve their server form contracts inside the redesigned shared shell', () => {
    assert.match(authPages.login, /store\.form\(\)/);
    assert.match(authPages.login, /PasskeyVerify/);
    assert.match(authPages.login, /data-test="login-button"/);
    assert.match(authPages.register, /store\.form\(\)/);
    assert.match(
        authPages.register,
        /resetOnSuccess=\{\['password', 'password_confirmation'\]\}/,
    );
    assert.match(authPages.register, /data-test="register-user-button"/);
});

void test('credential contrast improvements are restricted to login and registration', () => {
    assert.match(
        authPages.login,
        /lenya-auth-credentials lenya-auth-credentials--login/,
    );
    assert.match(
        authPages.register,
        /lenya-auth-credentials lenya-auth-credentials--register/,
    );
    assert.match(
        authPages.authStyles,
        /\.lenya-auth-panel \.lenya-auth-credentials \[data-slot='input'\]/,
    );
    assert.match(
        authPages.authStyles,
        /\.dark \.lenya-auth-panel \.lenya-auth-credentials \[data-slot='input'\]/,
    );
    assert.match(authPages.authStyles, /::placeholder/);
    assert.match(authPages.authStyles, /:-webkit-autofill/);
    assert.match(authPages.authStyles, /forced-colors:\s*active/);
    assert.doesNotMatch(
        authPages.authStyles,
        /\.lenya-auth-panel\s+\[data-slot='input'\]/,
    );
    assert.doesNotMatch(authPages.shell, /lenya-auth-credentials/);
});

void test('entry-page heading contrast is enabled only for login and registration titles', () => {
    assert.match(authPages.shell, /title === 'ورود به حساب کاربری'/);
    assert.match(authPages.shell, /title === 'ساخت حساب کاربری'/);
    assert.match(authPages.shell, /lenya-auth-panel--credentials/);
    assert.match(
        authPages.authStyles,
        /\.lenya-auth-panel--credentials \.lenya-auth-heading h1/,
    );
    assert.match(
        authPages.authStyles,
        /\.dark \.lenya-auth-panel--credentials \.lenya-auth-heading h1/,
    );
});

void test('login and registration reuse the dashboard Paper Mesh with guest defaults', () => {
    assert.match(authPages.shell, /usePage<AuthPageProps>\(\)/);
    assert.match(
        authPages.shell,
        /dashboardBackground \?\? DEFAULT_DASHBOARD_BACKGROUND/,
    );
    assert.match(
        authPages.shell,
        /isCredentialEntry \? \(\s*<DashboardMeshGradient settings=\{dashboardBackground\} \/> \s*\) : null/,
    );
    assert.match(authPages.shell, /lenya-auth-shell--credentials/);
    assert.match(
        authPages.inertiaMiddleware,
        /'dashboardBackground' => fn \(\) => \$user !== null\s*\? app\(DashboardThemeService::class\)->configurationFor\(\$user\)\s*:\s*DashboardBackgroundConfiguration::defaults\(\)/,
    );
    assert.match(authPages.meshBackground, /@paper-design\/shaders-react/);
    assert.match(authPages.meshBackground, /maxPixelCount=\{1_500_000\}/);
    assert.match(authPages.meshBackground, /prefers-reduced-motion: reduce/);
    assert.match(
        authPages.authStyles,
        /\.lenya-auth-shell--credentials > \.dashboard-mesh-gradient/,
    );
    assert.match(
        authPages.authStyles,
        /\.lenya-auth-shell--credentials > \.lenya-auth-frame/,
    );
});
