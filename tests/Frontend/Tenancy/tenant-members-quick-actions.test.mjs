import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const page = readFileSync(
    fromRoot('../../../resources/js/pages/tenancy/members/index.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const controller = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Tenancy/TenantMembersController.php',
    ),
    'utf8',
);
const service = readFileSync(
    fromRoot('../../../app/Services/Tenancy/ManageTenantMembers.php'),
    'utf8',
);

void test('Tenant member quick actions preserve server authority and provide accessible feedback', () => {
    const source = page.replace(/\s+/g, ' ');

    assert.match(source, /member\.canChangeStatus &&/);
    assert.match(
        source,
        /router\.patch\( `\/tenant\/members\/\$\{member\.id\}\/status`/,
    );
    assert.match(source, /disabled=\{\s*updatingId !== null/);
    assert.match(source, /onSuccess: \(\) => setFeedback/);
    assert.match(source, /onError: \(\) => setFeedback/);
    assert.match(
        source,
        /role=\{feedback\.type === 'alert' \? 'alert' : 'status'\}/,
    );
        assert.match(
        source,
        /aria-live=\{\s*feedback\.type === 'alert'\s*\?\s*'assertive'\s*:\s*'polite'\s*\}/,
    );
    assert.match(source, /tenant\.members\.updating/);

    assert.match(
        controller,
        /'status' => \['required', 'in:active,inactive'\]/,
    );
    assert.match(
        service,
        /Only an active Tenant owner can manage Tenant memberships/,
    );
    assert.match(service, /\$targetMembership->role === 'owner'/);
    assert.match(service, /\$lockedMember->disabled_at !== null/);
});

void test('tenant member quick-action feedback is translated in all supported locales', () => {
    const keys = [
        'tenant.members.updating',
        'tenant.members.statusUpdated',
        'tenant.members.statusUpdateFailed',
    ];
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];

    for (const language of languages) {
        const start = locale.indexOf(`    ${language}: {`);
        assert.notEqual(start, -1, `missing locale dictionary: ${language}`);
        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of keys) {
            assert.equal(
                dictionary.split(`'${key}':`).length - 1,
                1,
                `${language} must define ${key} exactly once`,
            );
        }
    }
});

void test('tenant member status action meets the 44px touch target', () => {
    const start = page.indexOf('{member.canChangeStatus && (');
    const end = page.indexOf('</Button>', start);
    const action = page.slice(start, end + 9);

    assert.ok(start >= 0 && end > start);
    assert.match(action, /size="sm"/);
    assert.match(action, /className="min-h-11"/);
    assert.match(action, /disabled=\{\s*updatingId !== null/);
});
