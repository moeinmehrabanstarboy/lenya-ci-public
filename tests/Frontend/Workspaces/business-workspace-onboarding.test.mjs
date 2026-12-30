import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const picker = read('../../../resources/js/components/workspaces/BusinessProfilePicker.tsx');
const page = read('../../../resources/js/pages/workspaces/create.tsx');
const stepper = read('../../../resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx');
const styles = read('../../../resources/css/business-workspace-onboarding.css');
const appCss = read('../../../resources/css/app.css');
const card = read('../../../resources/js/components/ui/card.tsx');
const organizationSection = read('../../../resources/js/components/workspaces/core/OrganizationSection.tsx');

test('business profile discovery uses search and visible family cards instead of long selects', () => {
    assert.match(picker, /type="search"/);
    assert.match(picker, /families\.map\(/);
    assert.match(picker, /profiles\s*\.filter\(/);
    assert.match(picker, /SEARCH_ALIASES/);
    assert.match(picker, /\.slice\(0, 5\)/);
    assert.match(picker, /aria-pressed=\{selected\}/);
    assert.doesNotMatch(picker, /<select\b/);
});

test('profile discovery keeps the complete catalog available while prioritizing common profiles', () => {
    assert.match(picker, /POPULAR_PROFILES/);
    assert.match(picker, /مشاهده همه/);
    assert.match(picker, /showAllProfiles/);
    assert.match(picker, /selectedProfileId/);
});

test('workspace creation uses a four-stage journey and retains the existing POST contract', () => {
    assert.match(page, /'انتخاب کسب‌وکار'[\s\S]*'هویت سازمان'[\s\S]*'اطلاعات تکمیلی'[\s\S]*'بازبینی'/);
    assert.match(page, /<BusinessProfilePicker/);
    assert.match(page, /post\('\/workspaces\/business'/);
    assert.match(page, /selectedPack\?\.platform_compatible/);
    assert.match(page, /activeStep === 3 &&/);
});

test('optional contact, address and local settings are grouped in the same optional stage', () => {
    const stageTwoCount = (page.match(/activeStep === 2 &&/g) ?? []).length;
    assert.equal(stageTwoCount, 3);
    assert.match(page, /'organization\.address': 2/);
    assert.match(page, /'organization\.timezone': 2/);
});

test('stepper responds to the number of steps instead of leaving an empty six-column layout', () => {
    assert.match(stepper, /steps\.length <= 4/);
    assert.match(stepper, /sm:grid-cols-4/);
});

test('onboarding surfaces keep keyboard focus, reduced motion and sidebar columns stable', () => {
    assert.match(styles, /:focus-visible/);
    assert.match(styles, /prefers-reduced-motion/);
    assert.match(styles, /grid-template-columns: 17\.5rem minmax\(0, 1fr\)/);
    assert.match(styles, /grid-template-columns: 4\.75rem minmax\(0, 1fr\)/);
    assert.match(styles, /overflow-y: scroll/);
    assert.match(appCss, /business-workspace-onboarding\.css/);
});

test('the active selection, identity and review sections are open on first paint', () => {
    assert.match(card, /defaultOpen\?: boolean/);
    assert.match(card, /defaultOpen=\{defaultOpen\}/);
    assert.match(organizationSection, /defaultOpen\?: boolean/);
    assert.match(organizationSection, /defaultOpen=\{defaultOpen\}/);
    for (const title of ['اطلاعات پایه فضای کاری', 'اطلاعات هویتی سازمان', 'بازبینی نهایی']) {
        const index = page.indexOf('title="' + title + '"');
        assert.notEqual(index, -1);
        assert.match(page.slice(index, index + 120), /defaultOpen/);
    }
});
