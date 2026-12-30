import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import * as ts from 'typescript';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');
const profile = read('../../../resources/js/pages/settings/profile.tsx');
const settingsLayout = read(
    '../../../resources/js/layouts/settings/layout.tsx',
);
const breadcrumbs = read('../../../resources/js/components/breadcrumbs.tsx');
const privacy = read('../../../resources/js/pages/settings/privacy.tsx');
const feedback = read('../../../resources/js/pages/settings/feedback.tsx');
const sessionFormDrafts = read(
    '../../../resources/js/lib/session-form-drafts.ts',
);
const appearance = read('../../../resources/js/pages/settings/appearance.tsx');
const app = read('../../../resources/js/app.tsx');
const appCss = read('../../../resources/css/app.css');
const workspaceSettings = read(
    '../../../resources/js/pages/workspaces/settings/edit.tsx',
);
const appearanceTabs = read(
    '../../../resources/js/components/appearance-tabs.tsx',
);
const avatar = read('../../../resources/js/pages/settings/avatar.tsx');
const locale = read('../../../resources/js/lib/locale.ts');
const settingsBrowserRouter = read(
    '../../../tests/Browser/Settings/router.php',
);
const settingsBrowserWorkflow = read(
    '../../../.github/workflows/settings-browser.yml',
);

const settingsShellKeys = [
    'settings.layout.title',
    'settings.layout.description',
    'settings.layout.navAria',
    'settings.nav.profile',
    'settings.nav.avatar',
    'settings.nav.security',
    'settings.nav.privacy',
    'settings.nav.feedback',
    'settings.nav.appearance',
];

const settingsKeys = [
    'profile.page.title',
    'profile.heading.title',
    'profile.heading.description',
    'profile.verification.title',
    'profile.verification.description',
    'profile.verification.sent',
    'profile.verification.aria',
    'profile.verification.resend',
    'profile.field.name',
    'profile.field.namePlaceholder',
    'profile.field.firstName',
    'profile.field.firstNamePlaceholder',
    'profile.field.lastName',
    'profile.field.lastNamePlaceholder',
    'profile.field.email',
    'profile.field.currentPassword',
    'profile.field.currentPasswordPlaceholder',
    'profile.field.currentPasswordHelp',
    'profile.action.save',
    'privacy.page.title',
    'privacy.heading.description',
    'privacy.analytics.title',
    'privacy.analytics.description',
    'privacy.analytics.enabled',
    'privacy.analytics.disabled',
    'privacy.action.saving',
    'privacy.action.disable',
    'privacy.action.enable',
    'privacy.consentDate',
    'privacy.recorded.title',
    'privacy.recorded.event',
    'privacy.recorded.context',
    'privacy.recorded.session',
    'privacy.recorded.examples',
    'privacy.retention',
    'privacy.notRecorded.title',
    'privacy.notRecorded.conversations',
    'privacy.notRecorded.credentials',
    'privacy.notRecorded.search',
    'privacy.notRecorded.ai',
    'privacy.disableNotice',
    'feedback.page.title',
    'feedback.heading.title',
    'feedback.heading.description',
    'feedback.success',
    'feedback.rating.label',
    'feedback.rating.aria',
    'feedback.category.label',
    'feedback.category.placeholder',
    'feedback.module.label',
    'feedback.feature.label',
    'feedback.none',
    'feedback.privacyNotice',
    'feedback.draft.available',
    'feedback.draft.restore',
    'feedback.draft.discard',
    'feedback.draft.saved',
    'feedback.draft.restored',
    'feedback.draft.discarded',
    'feedback.draft.storageError',
    'feedback.action.submitting',
    'feedback.action.submit',
    'feedback.category.missing_feature',
    'feedback.category.ease_of_use',
    'feedback.category.performance',
    'feedback.category.reliability',
    'feedback.category.support',
    'feedback.category.billing',
    'feedback.category.other',
    'feedback.module.dashboard',
    'feedback.module.subscriptions',
    'feedback.module.growth',
    'feedback.module.personalFinance',
    'feedback.module.workspace',
    'feedback.module.projects',
    'feedback.module.store',
    'feedback.module.operations',
    'feedback.module.manufacturing',
    'feedback.module.restaurant',
    'feedback.module.hospitality',
    'feedback.module.gaming',
    'feedback.module.payroll',
    'feedback.module.reports',
    'feedback.module.settings',
    'feedback.module.members',
    'feedback.module.integrations',
    'feedback.feature.workspacePersonal',
    'feedback.feature.workspaceBusiness',
    'feedback.feature.workspaceBranch',
    'workspace.settings.page.title',
    'workspace.settings.backToDashboard',
    'workspace.settings.heading',
    'workspace.settings.description',
    'workspace.settings.rename.title',
    'workspace.settings.rename.description',
    'workspace.settings.name.label',
    'workspace.settings.name.help',
    'workspace.settings.slug.label',
    'workspace.settings.slug.help',
    'workspace.settings.cancel',
    'workspace.settings.save',
    'workspace.settings.saving',
    'workspace.settings.archive.title',
    'workspace.settings.archive.description',
    'workspace.settings.archive.action',
    'workspace.settings.archive.loading',
    'workspace.settings.archive.dialog.title',
    'workspace.settings.archive.dialog.description',
    'workspace.settings.archive.confirm',
    'workspace.settings.copyLink',
    'workspace.settings.linkCopied',
    'workspace.settings.linkCopyFailed',
];

void test('profile settings use locale-aware copy and preserve email verification and profile controls', () => {
    assert.match(profile, /normalizeLocale\(localePreference\)/);
    assert.match(profile, /localeDirection\(locale\)/);
    assert.match(profile, /dir=\{direction\}/);
    assert.match(profile, /profileForm\.patch\('\/settings\/profile'/);
    assert.match(
        profile,
        /verificationForm\.post\('\/email\/verification-notification'\)/,
    );
    assert.match(profile, /value=\{profileForm\.data\.first_name\}/);
    assert.match(profile, /value=\{profileForm\.data\.last_name\}/);
    assert.match(profile, /name: \[data\.first_name\.trim\(\), data\.last_name\.trim\(\)\]/);
    assert.match(profile, /value=\{profileForm\.data\.email\}/);
    assert.match(profile, /canDeleteAccount=\{canDeleteAccount\}/);
    assert.match(profile, /id="email"[\s\S]{0,80}dir="ltr"/);
    assert.match(profile, /id="current_password"[\s\S]{0,100}dir="ltr"/);
    assert.match(profile, /role="status"/);
    assert.match(profile, /translate\(locale,\s*'profile\.page\.title'\)/);
    assert.doesNotMatch(profile, /[\u0600-\u06FF]/);
});

void test('privacy settings explain automatic structured collection without a toggle', () => {
    assert.match(privacy, /privacy\.analytics\.enabled/);
    assert.match(privacy, /privacy\.analytics\.description/);
    assert.match(privacy, /privacy\.recorded\.session/);
    assert.match(privacy, /privacy\.notRecorded\.credentials/);
    assert.match(privacy, /privacy\.export\.action/);
    assert.match(privacy, /CheckCircle2|Database|Fingerprint/);
    assert.match(privacy, /dir=\{direction\}/);
    assert.doesNotMatch(privacy, /analytics_consent|intelligence-consent|consentedAt|privacy\.action\.(enable|disable)/);
    assert.doesNotMatch(privacy, /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/);
});

void test('settings navigation has distinct icons and centered content', () => {
    for (const icon of ['UserRound', 'ShieldCheck', 'Database', 'MessageSquareText', 'Palette']) {
        assert.ok(settingsLayout.includes(icon), icon + ' settings icon must be present');
    }
    assert.match(settingsLayout, /mx-auto w-full max-w-xl/);
});

void test('pointer clicks suppress focus decoration while keyboard navigation keeps focus visible', () => {
    assert.match(app, /root\.dataset\.inputModality = 'pointer'/);
    assert.match(app, /event\.key === 'Tab'/);
    assert.match(appCss, /data-input-modality='pointer'/);
    assert.match(appCss, /:focus-visible/);
});

void test('feedback draft recovery is scoped to the signed-in user and current tab session', () => {
    assert.match(feedback, /auth\?: \{\s*user\?: \{\s*id\?: number \| string/);
    assert.match(feedback, /const draftUserId = auth\?\.user\?\.id/);
    assert.match(feedback, /readSessionFormDraft\(/);
    assert.match(feedback, /writeSessionFormDraft\(/);
    assert.match(feedback, /clearSessionFormDraft\(/);
    assert.match(feedback, /availableDraft !== null/);
    assert.match(feedback, /restoreDraft/);
    assert.match(feedback, /discardDraft/);
    assert.match(feedback, /form\.post\('\/settings\/feedback'/);

    assert.match(sessionFormDrafts, /window\.sessionStorage/);
    assert.match(sessionFormDrafts, /expiresAt/);
    assert.match(sessionFormDrafts, /SESSION_FORM_DRAFT_TTL_MS/);
    assert.match(sessionFormDrafts, /envelope\.userId !== String\(userId\)/);
    assert.match(sessionFormDrafts, /envelope\.expiresAt <= now/);
    assert.doesNotMatch(sessionFormDrafts, /localStorage/);

    for (const key of ['rating', 'category', 'module', 'feature_key']) {
        assert.ok(feedback.includes(key));
    }
    assert.ok(
        feedback.includes('Object.keys(draft).length === allowedKeys.length'),
    );
    assert.doesNotMatch(feedback, /message:\s*''|email:\s*''|phone:\s*''/);
});

void test('session form drafts enforce account scope, expiry, validation and safe storage failure', async () => {
    const transpiled = ts.transpileModule(sessionFormDrafts, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const drafts = await import(moduleUrl);
    const entries = new Map();
    const storage = {
        getItem(key) {
            return entries.has(key) ? entries.get(key) : null;
        },
        setItem(key, value) {
            entries.set(key, String(value));
        },
        removeItem(key) {
            entries.delete(key);
        },
    };
    const previousWindow = Object.getOwnPropertyDescriptor(
        globalThis,
        'window',
    );

    Object.defineProperty(globalThis, 'window', {
        configurable: true,
        value: { sessionStorage: storage },
    });

    try {
        const isRecord = (value) =>
            value !== null &&
            typeof value === 'object' &&
            !Array.isArray(value);
        const namespace = 'lenya.test.feedback';
        const userId = 42;
        const key = namespace + ':user:42';
        const values = {
            rating: 5,
            category: 'performance',
            module: 'dashboard',
            feature_key: '',
        };

        assert.equal(
            drafts.writeSessionFormDraft(namespace, null, values),
            false,
        );
        assert.equal(
            drafts.writeSessionFormDraft(namespace, '', values),
            false,
        );
        assert.equal(
            drafts.writeSessionFormDraft(
                namespace,
                userId,
                values,
                Number.MAX_SAFE_INTEGER,
            ),
            true,
        );
        assert.deepEqual(
            drafts.readSessionFormDraft(namespace, userId, isRecord),
            values,
        );
        assert.equal(
            drafts.readSessionFormDraft(namespace, 43, isRecord),
            null,
        );

        const savedEnvelope = JSON.parse(entries.get(key));
        assert.equal(savedEnvelope.userId, String(userId));
        const observedAt = Date.now();
        assert.ok(savedEnvelope.expiresAt > observedAt);
        assert.ok(
            savedEnvelope.expiresAt <=
                observedAt + drafts.SESSION_FORM_DRAFT_TTL_MS,
            'caller-supplied TTL must never exceed the 12-hour cap',
        );

        assert.equal(
            drafts.readSessionFormDraft(
                namespace,
                userId,
                isRecord,
                savedEnvelope.expiresAt,
            ),
            null,
        );
        assert.equal(entries.has(key), false, 'expired draft must be removed');

        assert.equal(
            drafts.writeSessionFormDraft(namespace, userId, values),
            true,
        );
        const invalidEnvelope = JSON.parse(entries.get(key));
        invalidEnvelope.version += 1;
        entries.set(key, JSON.stringify(invalidEnvelope));
        assert.equal(
            drafts.readSessionFormDraft(namespace, userId, isRecord),
            null,
        );
        assert.equal(
            entries.has(key),
            false,
            'unsupported schema must be removed',
        );

        assert.equal(
            drafts.writeSessionFormDraft(namespace, userId, values),
            true,
        );
        const foreignEnvelope = JSON.parse(entries.get(key));
        foreignEnvelope.userId = 'another-user';
        entries.set(key, JSON.stringify(foreignEnvelope));
        assert.equal(
            drafts.readSessionFormDraft(namespace, userId, isRecord),
            null,
        );
        assert.equal(
            entries.has(key),
            false,
            'mismatched user data must be removed',
        );

        assert.equal(
            drafts.writeSessionFormDraft(namespace, userId, values),
            true,
        );
        assert.equal(
            drafts.readSessionFormDraft(namespace, userId, () => false),
            null,
        );
        assert.equal(
            entries.has(key),
            false,
            'schema-invalid values must be removed',
        );

        entries.set(key, '{invalid-json');
        assert.equal(
            drafts.readSessionFormDraft(namespace, userId, isRecord),
            null,
        );
        assert.equal(entries.has(key), false, 'corrupt JSON must be removed');

        assert.equal(
            drafts.writeSessionFormDraft(namespace, userId, values),
            true,
        );
        assert.equal(drafts.clearSessionFormDraft(namespace, userId), true);
        assert.equal(entries.has(key), false);
        assert.equal(drafts.clearSessionFormDraft(namespace, null), false);

        Object.defineProperty(globalThis.window, 'sessionStorage', {
            configurable: true,
            get() {
                throw new Error('session storage denied');
            },
        });
        assert.equal(
            drafts.readSessionFormDraft(namespace, userId, isRecord),
            null,
        );
        assert.equal(
            drafts.writeSessionFormDraft(namespace, userId, values),
            false,
        );
        assert.equal(drafts.clearSessionFormDraft(namespace, userId), false);
    } finally {
        if (previousWindow) {
            Object.defineProperty(globalThis, 'window', previousWindow);
        } else {
            delete globalThis.window;
        }
    }
});

void test('feedback remains structured-only and posts the existing payload', () => {
    assert.match(feedback, /form\.post\('\/settings\/feedback'/);
    assert.match(feedback, /rating: 0/);
    assert.match(feedback, /category: ''/);
    assert.match(feedback, /module: ''/);
    assert.match(feedback, /feature_key: ''/);
    assert.match(feedback, /categoryLabelKeys\[category\.value\]/);
    assert.match(feedback, /moduleLabelKeys\[module\]/);
    assert.match(feedback, /featureLabelKeys\[feature\]/);
    assert.match(feedback, /feedback\.privacyNotice/);
    assert.match(feedback, /dir=\{direction\}/);
    assert.doesNotMatch(feedback, /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/);
});

void test('appearance controls retain accessible selection and locale wiring', () => {
    assert.match(appearance, /normalizeLocale\(props\.locale\)/);
    assert.match(appearance, /translate\(locale, 'appearance\.title'\)/);
    assert.match(appearance, /translate\(locale, 'appearance\.description'\)/);
    assert.match(appearance, /dir=\{localeDirection\(locale\)\}/);
    assert.match(appearanceTabs, /role="group"/);
    assert.match(appearanceTabs, /aria-pressed=\{appearance === value\}/);
    assert.match(
        appearanceTabs,
        /onClick=\{\(\) => \{\s*if \(appearance === value\) return;\s*updateAppearance\(value\);\s*void markOnboardingStepCompleted\('appearance'\);?\s*\}\}/,
    );
});

void test('avatar gallery uses localized figure names, XP requirements, and save status', () => {
    assert.match(avatar, /normalizeLocale\(localePreference\)/);
    assert.match(avatar, /localeDirection\(locale\)/);
    assert.match(avatar, /dir=\{direction\}/);
    assert.match(
        avatar,
        /new Intl\.NumberFormat\(\s*locale === 'fa' \? 'fa-IR' : locale,?\s*\)/,
    );
    assert.match(avatar, /router\.patch\(\s*'\/settings\/avatar'/);
    assert.match(avatar, /flame_avatar_figure: draftAvatar/);
    assert.match(avatar, /disabled=\{locked\}/);
    assert.match(avatar, /aria-pressed=\{selected\}/);
    assert.match(avatar, /avatarNameKeys\[option\.key\]/);
    assert.match(avatar, /avatarDescriptionKeys\[\s*option\.key\s*\]/);
    assert.match(avatar, /avatar\.requirement\.locked/);
    assert.match(avatar, /avatar\.save\.unsaved/);
    assert.match(avatar, /title: 'avatar\.page\.title'/);
    assert.doesNotMatch(avatar, /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/);
});

void test('avatar labels exist in each supported locale', () => {
    const avatarKeys = [
        'avatar.page.title',
        'avatar.heading.description',
        'avatar.preview.aria',
        'avatar.selected',
        'avatar.description',
        'avatar.xp',
        'avatar.livePreview',
        'avatar.gallery.title',
        'avatar.gallery.description',
        'avatar.gallery.unlockedCount',
        'avatar.requirement.locked',
        'avatar.requirement.base',
        'avatar.requirement.unlocked',
        'avatar.save.pending',
        'avatar.save.action',
        'avatar.save.error',
        'avatar.save.unsaved',
        'avatar.save.saved',
        'avatar.figure.keeper.name',
        'avatar.figure.keeper.description',
        'avatar.figure.visitor.name',
        'avatar.figure.visitor.description',
        'avatar.figure.sprout.name',
        'avatar.figure.sprout.description',
        'avatar.figure.sentinel.name',
        'avatar.figure.sentinel.description',
        'avatar.figure.lantern.name',
        'avatar.figure.lantern.description',
        'avatar.figure.flame.name',
        'avatar.figure.flame.description',
        'avatar.figure.warden.name',
        'avatar.figure.warden.description',
    ];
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
        for (const key of avatarKeys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('shared settings navigation and breadcrumbs follow the selected locale', () => {
    assert.match(settingsLayout, /normalizeLocale\(localePreference\)/);
    assert.match(settingsLayout, /localeDirection\(locale\)/);
    assert.match(settingsLayout, /lang=\{locale\} dir=\{direction\}/);
    assert.match(
        settingsLayout,
        /translate\(locale, 'settings\.layout\.title'\)/,
    );
    assert.match(settingsLayout, /translate\(locale, item\.title\)/);
    assert.match(breadcrumbs, /translate\(locale, item\.title\)/);
});

void test('settings localization keys are present in every supported locale', () => {
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of [...settingsKeys, ...settingsShellKeys]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('Settings browser QA serves Inertia settings routes through its isolated fixture router', () => {
    for (const route of [
        '/settings/profile',
        '/settings/appearance',
        '/settings/security',
        '/settings/avatar',
        '/settings/notifications',
    ]) {
        assert.ok(
            settingsBrowserRouter.includes("'" + route + "'"),
            'The fixture router must serve ' + route,
        );
    }

    assert.ok(
        settingsBrowserWorkflow.includes(
            'php -S 127.0.0.1:4175 -t . tests/Browser/Settings/router.php',
        ),
        'The Settings browser workflow must start the PHP fixture router.',
    );
    assert.ok(
        settingsBrowserRouter.includes("isset($_SERVER['HTTP_X_INERTIA'])"),
    );
    assert.ok(
        settingsBrowserRouter.includes(
            "header('X-Inertia-Location: ' . $path)",
        ),
    );
});

void test('business workspace settings are localized and direction-aware without changing operations', () => {
    assert.match(workspaceSettings, /normalizeLocale\(usePage/);
    assert.match(workspaceSettings, /localeDirection\(locale\)/);
    assert.match(workspaceSettings, /dir=\{direction\}/);
    assert.match(workspaceSettings, /direction === 'rtl' \?/);
    assert.match(
        workspaceSettings,
        /form\.patch\('\/workspaces\/' \+ workspace\.id \+ '\/settings'/,
    );
    assert.match(
        workspaceSettings,
        /router\.post\(\s*'\/workspaces\/' \+ workspace\.id \+ '\/archive'/,
    );
    assert.match(workspaceSettings, /canArchive &&/);
    assert.match(workspaceSettings, /<DialogContent dir=\{direction\}/);
    assert.doesNotMatch(workspaceSettings, /[\u0600-\u06FF]/);
    for (const key of [
        'workspace.settings.page.title',
        'workspace.settings.backToDashboard',
        'workspace.settings.heading',
        'workspace.settings.description',
        'workspace.settings.rename.title',
        'workspace.settings.rename.description',
        'workspace.settings.name.label',
        'workspace.settings.name.help',
        'workspace.settings.slug.label',
        'workspace.settings.slug.help',
        'workspace.settings.cancel',
        'workspace.settings.save',
        'workspace.settings.saving',
        'workspace.settings.archive.title',
        'workspace.settings.archive.description',
        'workspace.settings.archive.action',
        'workspace.settings.archive.loading',
        'workspace.settings.archive.dialog.title',
        'workspace.settings.archive.dialog.description',
        'workspace.settings.archive.confirm',
    ]) {
        assert.ok(
            workspaceSettings.includes("'" + key + "'"),
            'Workspace settings must use ' + key,
        );
    }
});

void test('workspace quick actions copy only a same-origin workspace URL and announce the result', () => {
    assert.match(workspaceSettings, /useClipboard\(\)/);
    assert.match(
        workspaceSettings,
        /new URL\(\s*'\/workspaces\/' \+ workspace\.id,\s*window\.location\.origin/,
    );
    assert.match(workspaceSettings, /copyText\(internalUrl\.toString\(\)\)/);
    assert.match(
        workspaceSettings,
        /toast\.success\([\s\S]*workspace\.settings\.linkCopied/,
    );
    assert.match(
        workspaceSettings,
        /toast\.error\([\s\S]*workspace\.settings\.linkCopyFailed/,
    );
    assert.match(workspaceSettings, /type="button"[\s\S]*copyWorkspaceLink/);
});

function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('profile cancellation action meets the 44px touch target', () => {
    assertSmallButtonsHave44pxTargets(profile, 1, 'profile');
});
