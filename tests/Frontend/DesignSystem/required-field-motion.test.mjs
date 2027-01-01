import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const component = readFileSync(
    fromRoot(
        '../../../resources/js/components/required-field-motion-indicators.tsx',
    ),
    'utf8',
);
const motionStyles = readFileSync(
    fromRoot('../../../resources/css/required-field-motion.css'),
    'utf8',
);
const appEntry = readFileSync(fromRoot('../../../resources/js/app.tsx'), 'utf8');
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const sharedControlStyles = readFileSync(
    fromRoot('../../../resources/css/app-ui-system.css'),
    'utf8',
);

void test('required controls stay quiet on initial load and activate after blur or a submit attempt', () => {
    assert.match(component, /input\[required\]/);
    assert.match(component, /textarea\[required\]/);
    assert.match(component, /select\[required\]/);
    assert.match(component, /\[aria-required="true"\]/);
    assert.match(component, /document\.addEventListener\('focusout', handleFocusOut, true\)/);
    assert.match(component, /document\.addEventListener\('invalid', handleInvalid, true\)/);
    assert.match(component, /document\.addEventListener\('submit', handleSubmit, true\)/);
    assert.match(component, /touchedFields\.has\(field\)/);
    assert.match(component, /submittedForms\.has\(form\)/);
    assert.match(component, /isEmptyRequiredControl\(field\)/);
    assert.match(component, /field\.getClientRects\(\)\.length > 0/);
});

void test('the shared indicator tracks dynamic fields and stays aligned during layout movement', () => {
    assert.match(component, /new MutationObserver\(scheduleUpdate\)/);
    assert.match(component, /new ResizeObserver\(scheduleUpdate\)/);
    assert.match(component, /getBoundingClientRect\(\)/);
    assert.match(component, /addEventListener\('scroll', scheduleUpdate, true\)/);
    assert.match(component, /visualViewport\?\.addEventListener/);
    assert.match(motionStyles, /pointer-events: none/);
    assert.match(component, /aria-hidden/);
});

void test('the marker is a short animated red trace and respects reduced motion', () => {
    assert.match(motionStyles, /stroke-dasharray:\s*10 90/);
    assert.match(motionStyles, /stroke-dashoffset:\s*-150/);
    assert.match(motionStyles, /@keyframes lenya-required-field-orbit/);
    assert.match(motionStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(motionStyles, /--lenya-color-danger/);
    assert.match(appCss, /@import\s+['"]\.\/required-field-motion\.css['"]/);
});

void test('native :invalid no longer paints every empty required field red on first render', () => {
    assert.doesNotMatch(
        sharedControlStyles,
        /:where\(input, textarea, select\):invalid/,
    );
    assert.match(sharedControlStyles, /\[aria-invalid='true'\]/);
    assert.match(appEntry, /<RequiredFieldMotionIndicators\s*\/>/);
});

void test('the shared indicator removes observers and listeners when its app lifetime ends', () => {
    assert.match(component, /mutationObserver\.disconnect\(\)/);
    assert.match(component, /resizeObserver\?\.disconnect\(\)/);
    assert.match(component, /overlay\.remove\(\)/);
    assert.match(component, /cancelAnimationFrame\(animationFrame\)/);
});
