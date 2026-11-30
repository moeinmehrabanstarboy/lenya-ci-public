import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const pages = {
    dashboard: 'resources/js/pages/dashboard.tsx',
    onboarding: 'resources/js/pages/workspaces/create.tsx',
    organization: 'resources/js/pages/workspaces/organization/edit.tsx',
    branches: 'resources/js/pages/workspaces/branches/index.tsx',
};

await test('all Core Workspace target pages exist', () => {
    for (const path of Object.values(pages)) {
        assert.equal(existsSync(resolve(root, path)), true, path + ' must exist');
    }
});

await test('business onboarding retains the existing nested payload keys', () => {
    const source = read(pages.onboarding);
    for (const key of [
        'name',
        'organization.name',
        'organization.legal_name',
        'organization.business_type',
        'organization.registration_number',
        'organization.tax_id',
        'organization.email',
        'organization.phone',
        'organization.website',
        'organization.country_code',
        'organization.province',
        'organization.city',
        'organization.address',
        'organization.postal_code',
        'organization.timezone',
        'organization.currency',
    ]) {
        assert.ok(source.includes(key), 'missing onboarding key: ' + key);
    }
});

await test('Inertia endpoints match the existing web routes', () => {
    const onboarding = read(pages.onboarding);
    const organization = read(pages.organization);
    const branches = read(pages.branches);
    assert.match(onboarding, /post\('\/workspaces\/business'/);
    assert.match(organization, /put\('\/organizations\/'\s*\+\s*organization\.id/);
    assert.match(branches, /post\('\/workspaces\/'\s*\+\s*workspace\.id\s*\+\s*'\/branches'/);
    assert.match(branches, /put\('\/branches\/'\s*\+\s*editing\.id/);
    assert.match(branches, /router\.delete\('\/branches\/'\s*\+\s*pendingDelete\.id/);
});

await test('pages expose empty and validation-error states', () => {
    const dashboard = read(pages.dashboard);
    const onboarding = read(pages.onboarding);
    const organization = read(pages.organization);
    const branches = read(pages.branches);
    assert.match(dashboard, /WorkspaceEmptyState/);
    assert.match(onboarding, /role="alert"/);
    assert.match(onboarding, /InputError/);
    assert.match(organization, /InputError/);
    assert.match(organization, /Object\.keys\(form\.errors\)/);
    assert.match(branches, /WorkspaceEmptyState/);
    assert.match(branches, /InputError/);
    assert.match(branches, /pendingDelete/);
});

await test('UI does not introduce mock API calls or browser persistence', () => {
    for (const path of Object.values(pages)) {
        const source = read(path);
        assert.doesNotMatch(source, /\bfetch\s*\(|\baxios\s*\.|localStorage|sessionStorage/);
    }
});

await test('changed paths stay within the Core Workspace UX scope', () => {
    const base = 'f24b12caf42f8f21b4a5e18433544a9df031c5e2';
    const changed = execFileSync('git', ['diff', '--name-only', base + '..HEAD'], { cwd: root, encoding: 'utf8' })
        .split(/\r?\n/)
        .filter(Boolean);
    const allowed = (path) =>
        Object.values(pages).includes(path) ||
        path.startsWith('resources/js/components/workspaces/core/') ||
        path.startsWith('docs/product/core-workspace-ux/') ||
        path.startsWith('tests/Frontend/CoreWorkspace/');
    assert.ok(changed.length > 0, 'expected Core Workspace UX changes in this branch');
    assert.deepEqual(changed.filter((path) => !allowed(path)), [], 'out-of-scope files changed');
    assert.equal(changed.some((path) => path === 'resources/js/pages/workspaces/members/index.tsx'), false);
    assert.equal(changed.some((path) => path.startsWith('resources/js/pages/workspaces/operations/')), false);
    assert.equal(changed.some((path) => path.startsWith('resources/js/components/workspaces/operations/')), false);
});
