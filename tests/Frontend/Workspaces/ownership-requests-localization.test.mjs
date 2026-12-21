import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const component = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceOwnershipRequests.tsx',
    ),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('ownership requests use localized messages, dates and directional dialog layout', () => {
    assert.match(component, /usePage<\{ locale\?: string \}>\(\)/);
    assert.match(component, /normalizeLocale\(usePage/);
    assert.match(component, /const direction = localeDirection\(locale\)/);
    assert.match(component, /<section\s+dir=\{direction\}/);
    assert.match(component, /<DialogContent dir=\{direction\}/);
    assert.match(
        component,
        /formatLocaleDateTime\(transfer\.expiresAt, locale\)/,
    );
    assert.doesNotMatch(component, /formatPersianDateTime/);
    assert.doesNotMatch(component, /[\u0600-\u06FF]/);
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
        for (const key of [
            'ownership.title',
            'ownership.description',
            'ownership.success.accepted',
            'ownership.success.declined',
            'ownership.error.submit',
            'ownership.pending',
            'ownership.error.tenantSwitch',
            'ownership.confirm.decline',
            'ownership.fallback.workspace',
            'ownership.fallback.owner',
            'ownership.request.from',
            'ownership.request.accountSpace',
            'ownership.request.expiresIn',
            'ownership.action.accept',
            'ownership.action.decline',
            'ownership.dialog.title',
            'ownership.dialog.description',
            'ownership.password.label',
            'ownership.password.required',
            'ownership.dialog.cancel',
            'ownership.dialog.confirm',
            'ownership.dialog.submitting',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('ownership transfer safeguards remain intact', () => {
    assert.match(
        component,
        /accept \? \{ current_password: password \} : \{\}/,
    );
    assert.match(component, /current_password/);
    assert.match(component, /currentPassword\.length === 0/);
    assert.match(component, /onSuccess: submit/);
    assert.match(component, /\/tenant\/switch/);
    assert.match(component, /pendingId !== null/);
});
