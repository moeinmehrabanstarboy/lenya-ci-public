import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const guide = readFileSync(
    fromRoot('../../../resources/js/components/contextual-help.tsx'),
    'utf8',
);
const shell = readFileSync(
    fromRoot('../../../resources/js/components/app-shell.tsx'),
    'utf8',
);
const preferenceService = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const preferenceRoute = readFileSync(
    fromRoot('../../../routes/settings.php'),
    'utf8',
);

void test('contextual guides cover the main Lenya workspace contexts', () => {
    for (const id of [
        'dashboard',
        'appearance',
        'assistant',
        'finance',
        'workspace',
        'admin',
        'general',
    ]) {
        assert.match(guide, new RegExp(`id: '${id}'`));
        assert.ok(preferenceService.includes(`'${id}'`));
    }

    assert.match(guide, /function resolveGuide\(url: string\)/);
    assert.match(guide, /path\.startsWith\('\/personal-finance'\)/);
});

void test('contextual guides provide an accessible short tour and remain manually discoverable', () => {
    assert.match(guide, /aria-valuenow=\{step \+ 1\}/);
    assert.match(guide, /aria-live="polite"/);
    assert.match(guide, /sessionStorage\.getItem/);
    assert.match(
        guide,
        /aria-label="راهنما؛ باز کردن راهنمای هوشمند این صفحه"/,
    );
    assert.match(guide, /دیگر این راهنما را خودکار نمایش نده/);
    assert.match(guide, /href="\/docs"/);
});

void test('help dismissal is persisted with CSRF and account-scoped backend preferences', () => {
    assert.match(guide, /fetch\(\s*'\/settings\/preferences\/contextual-help'/);
    assert.match(guide, /X-CSRF-TOKEN/);
    assert.match(preferenceService, /setContextualHelpDismissed/);
    assert.match(preferenceService, /contextual_help_dismissed\./);
    assert.match(
        preferenceRoute,
        /settings\.preferences\.contextual-help\.update/,
    );
    assert.match(preferenceService, /where\('user_id', \$user->getKey\(\)\)/);
});

void test('the contextual help control is mounted in both app shell variants', () => {
    assert.match(
        shell,
        /import ContextualHelp from '@\/components\/contextual-help'/,
    );
    assert.equal((shell.match(/<ContextualHelp \/>/g) ?? []).length, 2);
});
