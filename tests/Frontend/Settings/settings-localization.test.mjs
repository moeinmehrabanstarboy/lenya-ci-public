import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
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
const appearance = read('../../../resources/js/pages/settings/appearance.tsx');
const appearanceTabs = read(
    '../../../resources/js/components/appearance-tabs.tsx',
);
const avatar = read('../../../resources/js/pages/settings/avatar.tsx');
const locale = read('../../../resources/js/lib/locale.ts');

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
];

void test(
    'profile settings preserve localized copy and account controls',
    () => {
        assert.match(profile, /normalizeLocale\(localePreference\)/);
        assert.match(profile, /localeDirection\(locale\)/);
        assert.match(profile, /dir=\{direction\}/);
        assert.match(profile, /profileForm\.patch\('\/settings\/profile'/);
        assert.match(
            profile,
            /verificationForm\.post\('\/email\/verification-notification'\)/,
        );
        assert.match(profile, /value=\{profileForm\.data\.name\}/);
        assert.match(profile, /value=\{profileForm\.data\.email\}/);
        assert.match(profile, /canDeleteAccount=\{canDeleteAccount\}/);
        assert.match(
            profile,
            /accountDeletionRequest \? \([\s\S]*?\) : canRequestDeletionReview \? \(/,
        );
        assert.match(profile, /accountDeletionRequest/);
        assert.match(profile, /deletionRequestForm\.post/);
        assert.match(profile, /accountDeletionRequest\.status === 'pending'/);
        assert.match(
            profile,
            /deletionRequestForm\.delete\('\/settings\/profile\/deletion-request'/,
        );
        assert.match(profile, /settings\/profile\/deletion-request/);
        assert.match(profile, /id="email"[\s\S]{0,80}dir="ltr"/);
        assert.match(profile, /id="current_password"[\s\S]{0,100}dir="ltr"/);
        assert.match(profile, /role="status"/);
        assert.match(profile, /translate\(locale,\s*'profile\.page\.title'\)/);
        assert.doesNotMatch(profile, /[\u0600-\u06FF]/);
    },
);

void test(
    'privacy controls keep opt-in consent and transparent retention details',
    () => {
        assert.match(privacy, /useForm\(\{ analytics_consent: true \}\)/);
        assert.match(privacy, /useForm\(\{ analytics_consent: false \}\)/);
        assert.match(privacy, /\/settings\/privacy\/intelligence-consent/);
        assert.match(privacy, /formatLocaleDateTime\(consentedAt, locale\)/);
        assert.match(privacy, /privacy\.disableNotice/);
        assert.match(privacy, /privacy\.recorded\.session/);
        assert.match(privacy, /privacy\.notRecorded\.credentials/);
        assert.match(privacy, /dir=\{direction\}/);
        assert.doesNotMatch(
            privacy,
            /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/,
        );
    },
);

void test(
    'feedback remains structured-only and posts the existing payload',
    () => {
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
        assert.doesNotMatch(
            feedback,
            /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/,
        );
    },
);

void test(
    'appearance controls retain accessible selection and locale wiring',
    () => {
        assert.match(appearance, /normalizeLocale\(props\.locale\)/);
        assert.match(appearance, /translate\(locale, 'appearance\.title'\)/);
        assert.match(
            appearance,
            /translate\(locale, 'appearance\.description'\)/,
        );
        assert.match(appearance, /dir=\{localeDirection\(locale\)\}/);
        assert.match(appearanceTabs, /role="group"/);
        assert.match(appearanceTabs, /aria-pressed=\{appearance === value\}/);
        assert.match(appearanceTabs, /onClick=\{\(\) => \{/);
        assert.match(appearanceTabs, /if \(appearance === value\) return;/);
        assert.match(appearanceTabs, /updateAppearance\(value\);/);
        assert.match(appearanceTabs, /markOnboardingStepCompleted\('appearance'\)/);
    },
);

void test(
    'avatar gallery keeps localized labels, XP requirements, and save status',
    () => {
        assert.match(avatar, /normalizeLocale\(localePreference\)/);
        assert.match(avatar, /localeDirection\(locale\)/);
        assert.match(avatar, /dir=\{direction\}/);
        assert.match(avatar, /new Intl\.NumberFormat\(/);
        assert.match(avatar, /locale === 'fa' \? 'fa-IR' : locale/);
        assert.match(avatar, /router\.patch\(\s*'\/settings\/avatar'/);
        assert.match(avatar, /flame_avatar_figure: draftAvatar/);
        assert.match(avatar, /disabled=\{locked\}/);
        assert.match(avatar, /aria-pressed=\{selected\}/);
        assert.match(avatar, /avatarNameKeys\[option\.key\]/);
        assert.match(avatar, /avatarDescriptionKeys\[\s*option\.key\s*\]/);
        assert.match(avatar, /avatar\.requirement\.locked/);
        assert.match(avatar, /avatar\.save\.unsaved/);
        assert.match(avatar, /title: 'avatar\.page\.title'/);
        assert.doesNotMatch(
            avatar,
            /[\u0600-\u06FF]|toLocaleString\('fa-IR'\)/,
        );
    },
);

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

void test(
    'shared settings navigation and breadcrumbs follow the selected locale',
    () => {
        assert.match(settingsLayout, /normalizeLocale\(localePreference\)/);
        assert.match(settingsLayout, /localeDirection\(locale\)/);
        assert.match(settingsLayout, /lang=\{locale\} dir=\{direction\}/);
        assert.match(
            settingsLayout,
            /translate\(locale, 'settings\.layout\.title'\)/,
        );
        assert.match(settingsLayout, /translate\(locale, item\.title\)/);
        assert.match(breadcrumbs, /translate\(locale, item\.title\)/);
    },
);

void test(
    'settings localization keys are present in every supported locale',
    () => {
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
    },
);
