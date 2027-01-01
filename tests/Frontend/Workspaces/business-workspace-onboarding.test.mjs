import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const picker = read(
    '../../../resources/js/components/workspaces/BusinessProfilePicker.tsx',
);
const page = read('../../../resources/js/pages/workspaces/create.tsx');
const stepper = read(
    '../../../resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx',
);
const styles = read('../../../resources/css/business-workspace-onboarding.css');
const sidebarStyles = read('../../../resources/css/app-workspace-sidebar.css');
const appCss = read('../../../resources/css/app.css');
const card = read('../../../resources/js/components/ui/card.tsx');
const organizationSection = read(
    '../../../resources/js/components/workspaces/core/OrganizationSection.tsx',
);
const quotaNotice = read(
    '../../../resources/js/components/workspaces/core/WorkspaceQuotaNotice.tsx',
);

await test('business profile discovery uses search and visible family cards instead of long selects', () => {
    assert.match(picker, /type="search"/);
    assert.match(picker, /families\.map\(/);
    assert.match(picker, /profiles\s*\.filter\(/);
    assert.match(picker, /SEARCH_ALIASES/);
    assert.match(picker, /\.slice\(0, 5\)/);
    assert.match(picker, /aria-pressed=\{selected\}/);
    assert.doesNotMatch(picker, /<select\b/);
    assert.ok(
        picker.includes(".replace(/[\\u200c\\u200e\\u200f]|\\p{M}/gu, '')"),
        'Search normalization removes Persian diacritics and directional marks.',
    );
});

await test('profile discovery keeps the complete catalog available while prioritizing common profiles', () => {
    assert.match(picker, /POPULAR_PROFILES/);
    assert.match(picker, /مشاهده همه/);
    assert.match(picker, /showAllProfiles/);
    assert.match(picker, /selectedProfileId/);
});

await test('workspace creation uses a four-stage journey and retains the existing POST contract', () => {
    assert.match(
        page,
        /'انتخاب کسب‌وکار'[\s\S]*'هویت سازمان'[\s\S]*'اطلاعات تکمیلی'[\s\S]*'بازبینی'/,
    );
    assert.match(page, /<BusinessProfilePicker/);
    assert.match(page, /post\('\/workspaces\/business'/);
    assert.match(page, /selectedPack\?\.platform_compatible/);
    assert.match(page, /activeStep === 3 &&/);
});

await test('optional contact, address and local settings are grouped in the same optional stage', () => {
    const stageTwoCount = (page.match(/activeStep === 2 &&/g) ?? []).length;
    assert.equal(stageTwoCount, 3);
    assert.match(page, /'organization\.address': 2/);
    assert.match(page, /'organization\.timezone': 2/);
});

await test('stepper responds to the number of steps instead of leaving an empty six-column layout', () => {
    assert.match(stepper, /steps\.length <= 4/);
    assert.match(stepper, /sm:grid-cols-4/);
});

await test('onboarding surfaces keep keyboard focus, reduced motion and sidebar columns stable', () => {
    assert.match(styles, /:focus-visible/);
    assert.match(styles, /prefers-reduced-motion/);
    assert.match(styles, /grid-template-columns: 17\.5rem minmax\(0, 1fr\)/);
    assert.match(styles, /grid-template-columns: 4\.75rem minmax\(0, 1fr\)/);
    assert.match(styles, /overflow-y: scroll/);
    assert.doesNotMatch(
        styles,
        /\\.lenya-workspace-shell:has\\(\\.workspace-onboarding-page\\)\\s+\\.lenya-workspace-sidebar\\s*\\{[^}]*width:\\s*100%/s,
        'The onboarding route must not expand the fixed sidebar to the viewport width.',
    );
    assert.match(
        sidebarStyles,
        /@media \\(min-width: 1280px\\)[\\s\\S]*?\\.lenya-workspace-sidebar\\s*\\{[\\s\\S]*?width:\\s*17\\.5rem;/,
    );
    assert.match(appCss, /business-workspace-onboarding\.css/);
});

await test('onboarding form sections stay inline and are visually distinct from interactive task launchers', () => {
    assert.match(organizationSection, /<section/);
    assert.match(organizationSection, /data-form-section="inline"/);
    assert.doesNotMatch(
        organizationSection,
        /<Card|forceCollapsible|Collapsible/,
    );
    assert.match(organizationSection, /border-b border-border\/60/);
    assert.match(card, /forceCollapsible\?: boolean/);
    assert.doesNotMatch(page, /<OrganizationSection[^>]*defaultOpen/);
    for (const title of [
        'اطلاعات پایه فضای کاری',
        'اطلاعات هویتی سازمان',
        'بازبینی نهایی',
    ]) {
        assert.ok(page.includes('title="' + title + '"'));
    }
});

await test('the onboarding hero is removed and the selected business replaces the long discovery picker in place', () => {
    assert.doesNotMatch(
        page,
        /workspace-onboarding-hero|workspace-onboarding-eyebrow/,
    );
    assert.match(page, /selectedProfile \? \(/);
    assert.match(page, /workspace-profile-selected__summary/);
    assert.match(page, /<strong>\{selectedProfile\.name\}<\/strong>/);
    assert.match(page, /onClick=\{clearProfileSelection\}/);
    assert.match(page, /id="workspace-name"/);
    const selectedPanel = page.indexOf('{selectedProfile ? (');
    assert.notEqual(selectedPanel, -1);
    assert.ok(
        page.indexOf('<BusinessProfilePicker', selectedPanel) > selectedPanel,
    );
});

await test('workspace quota is a compact icon trigger with a dismissing, keyboard-accessible detail card', () => {
    assert.match(quotaNotice, /onMouseEnter=\{\(\) => setIsExpanded\(true\)\}/);
    assert.match(
        quotaNotice,
        /onMouseLeave=\{\(\) => setIsExpanded\(false\)\}/,
    );
    assert.match(quotaNotice, /onFocusCapture/);
    assert.match(quotaNotice, /aria-expanded=\{isExpanded\}/);
    assert.match(quotaNotice, /aria-hidden=\{!isExpanded\}/);
    assert.match(quotaNotice, /workspace-quota-details/);
    assert.match(styles, /\.lenya-workspace-quota__panel\.is-open/);
    assert.match(styles, /\.lenya-workspace-quota__trigger:focus-visible/);
});

await test('profile search focus uses a quiet neutral treatment instead of the interactive blue border', () => {
    assert.match(
        styles,
        /workspace-profile-picker__search-control:focus-within/,
    );
    assert.match(styles, /color-mix\(in srgb, var\(--lenya-color-content\)/);
    assert.doesNotMatch(
        styles,
        /workspace-profile-picker__search-control:focus-within\s*\{[^}]*var\(--lenya-color-interactive\)/s,
    );
});
