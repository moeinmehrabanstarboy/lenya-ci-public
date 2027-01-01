import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const checklist = readFileSync(
    fromRoot(
        '../../../resources/js/components/progressive-onboarding-checklist.tsx',
    ),
    'utf8',
);
const localeMessages = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

const profilePage = readFileSync(
    fromRoot('../../../resources/js/pages/settings/profile.tsx'),
    'utf8',
);
const docsPage = readFileSync(
    fromRoot('../../../resources/js/pages/docs/index.tsx'),
    'utf8',
);
const workspacePage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/index.tsx'),
    'utf8',
);
const appearanceTabs = readFileSync(
    fromRoot('../../../resources/js/components/appearance-tabs.tsx'),
    'utf8',
);
const appearancePalette = readFileSync(
    fromRoot('../../../resources/js/components/appearance-palette.tsx'),
    'utf8',
);
const appearanceDensity = readFileSync(
    fromRoot('../../../resources/js/components/appearance-density.tsx'),
    'utf8',
);
const appearanceLanguage = readFileSync(
    fromRoot(
        '../../../resources/js/components/appearance-language-selector.tsx',
    ),
    'utf8',
);
const dashboard = readFileSync(
    fromRoot('../../../resources/js/pages/dashboard.tsx'),
    'utf8',
);
const service = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const progressHelper = readFileSync(
    fromRoot('../../../resources/js/lib/onboarding-progress.ts'),
    'utf8',
);
const request = readFileSync(
    fromRoot(
        '../../../app/Http/Requests/Settings/UpdateOnboardingStepRequest.php',
    ),
    'utf8',
);
const route = readFileSync(fromRoot('../../../routes/settings.php'), 'utf8');

void test('the short onboarding checklist is mounted on the personal dashboard', () => {
    assert.match(dashboard, /<ProgressiveOnboardingChecklist \/>/);
    assert.match(checklist, /translate\(locale, 'onboarding\.title'\)/);
    assert.match(checklist, /translate\(locale, 'onboarding\.description'\)/);
});

void test('the checklist offers only real Lenya destinations', () => {
    for (const href of [
        '/settings/profile',
        '/settings/appearance',
        '/workspaces',
        '/docs',
    ]) {
        assert.ok(checklist.includes(`href: '${href}'`));
    }
});

void test('checklist progress is accessible, reversible and account-persisted', () => {
    assert.match(checklist, /role="progressbar"/);
    assert.match(checklist, /localeDirection\(locale\)/);
    assert.match(checklist, /translate\(locale, step\.titleKey\)/);
    assert.match(checklist, /aria-valuenow=\{progress\}/);
    assert.match(checklist, /aria-live="polite"/);
    assert.match(
        checklist,
        /lastServerStatusesSignature\.current === serverStatusesSignature/,
    );
    assert.match(checklist, /pendingStep !== null/);
    assert.match(checklist, /EMPTY_STEP_STATUS/);
    assert.match(checklist, /X-CSRF-TOKEN/);
    assert.match(checklist, /fetch\(\s*'\/settings\/preferences\/onboarding'/);
    assert.match(checklist, /updateStep\(step\.id, 'skipped'\)/);
    assert.match(checklist, /updateStep\(step\.id, 'pending'\)/);
    assert.match(service, /setOnboardingStepState/);
    assert.match(service, /where\('user_id', \$user->getKey\(\)\)/);
    assert.match(request, /ONBOARDING_STEPS/);
    assert.match(route, /settings\.preferences\.onboarding\.update/);
});

void test('workspace onboarding copy adapts to the current subscription quota', () => {
    assert.match(
        checklist,
        /props\.tenancy\?\.subscription\?\.businessWorkspace/,
    );
    assert.match(checklist, /workspaceQuota\?\.mode === 'none'/);
    assert.match(checklist, /workspaceQuota\?\.canCreate === true/);
    assert.match(checklist, /workspaceQuota\.used >= workspaceQuota\.limit/);
    assert.match(
        checklist,
        /step\.id === 'workspace'[\s\S]*workspaceDescriptionKey/,
    );
    for (const key of [
        'personalDescription',
        'availableDescription',
        'limitDescription',
    ]) {
        assert.equal(
            (
                localeMessages.match(
                    new RegExp(
                        "'onboarding\\.step\\.workspace\\." + key + "':",
                        'g',
                    ),
                ) ?? []
            ).length,
            5,
            'Missing five-language workspace onboarding copy: ' + key,
        );
    }
});

void test('onboarding checklist links and status actions meet 44px touch targets', () => {
    const buttons = [...checklist.matchAll(/<Button\b[^>]*>/g)].map(
        (match) => match[0],
    );
    const smallButtons = buttons.filter((button) => /size="sm"/.test(button));

    assert.equal(smallButtons.length, 3);
    for (const button of smallButtons) {
        assert.match(button, /className="min-h-11"/);
    }

    assert.match(checklist, /<Link[\s\S]*?className="[^"]*min-h-11[^"]*"/);
    assert.doesNotMatch(checklist, /min-h-10/);
});

void test('automatic onboarding completion records analytics only after persistence succeeds', () => {
    assert.match(
        progressHelper,
        /if \(!response\.ok\) return false;[\s\S]*completedStepsThisSession\.add\(step\);[\s\S]*recordPlatformFeatureUse\([\s\S]*'experience'[\s\S]*'experience\.onboarding\.step\.complete'/,
    );
    assert.match(
        progressHelper,
        /window\.dispatchEvent\([\s\S]*lenya:onboarding-step-completed/,
    );
    assert.match(
        progressHelper,
        /completedStepsThisSession\.has\(step\)[\s\S]*inFlightSteps\.has\(step\)/,
    );
});

void test('all onboarding steps complete only after their real product actions', () => {
    assert.match(
        profilePage,
        /onSuccess:[\s\S]*markOnboardingStepCompleted\('profile'\)/,
    );
    assert.match(
        appearanceTabs,
        /updateAppearance\(value\);[\s\S]*markOnboardingStepCompleted\('appearance'\)/,
    );
    assert.match(
        appearancePalette,
        /if \(saved\)[\s\S]*markOnboardingStepCompleted\('appearance'\)/,
    );
    assert.match(
        appearanceDensity,
        /setSyncStatus\('saved'\);[\s\S]*markOnboardingStepCompleted\('appearance'\)/,
    );
    assert.match(
        appearanceLanguage,
        /await markOnboardingStepCompleted\('appearance'\);[\s\S]*window\.location\.reload\(\)/,
    );
    assert.match(
        workspacePage,
        /if \(workspaces\.length > 0\)[\s\S]*markOnboardingStepCompleted\('workspace'\)/,
    );
    assert.match(
        docsPage,
        /if \(hasAuthenticatedUser\)[\s\S]*markOnboardingStepCompleted\('learning'\)/,
    );
});

void test('profile settings do not expose account deletion or deletion-review controls', () => {
    assert.doesNotMatch(
        profilePage,
        /DeleteUser|canDeleteAccount|canRequestDeletionReview|accountDeletionRequest|deletion-request|security\.delete/,
    );
});
