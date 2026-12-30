import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const page = readFileSync(
    'resources/js/pages/admin/growth/agent/index.tsx',
    'utf8',
);
const styles = readFileSync('resources/css/growth-agent-experience.css', 'utf8');
const appStyles = readFileSync('resources/css/app.css', 'utf8');
const packageJson = JSON.parse(readFileSync('package.json', 'utf8'));

void test('Growth Agent presents a clear, accessible non-modal waiting state', () => {
    assert.match(page, /growth-agent-thinking-panel/);
    assert.match(page, /aria-busy={form\.processing}/);
    assert.match(page, /role="status"/);
    assert.match(page, /aria-live="polite"/);
    assert.match(page, /درخواست تحلیل در حال پردازش است/);
    assert.match(page, /زمان سپری‌شده/);
    assert.match(page, /درصد پیشرفت\\s+غیرواقعی نمایش نمی‌دهد/);
});

void test('Growth Agent keeps the prompt editable while preventing duplicate requests', () => {
    assert.match(page, /value={form\.data\.prompt}/);
    assert.match(page, /form\.setData\('prompt', event\.target\.value\)/);
    assert.doesNotMatch(
        page,
        /<textarea[\s\S]*?disabled=\{form\.processing\}[\s\S]*?<\/textarea>/,
    );
    assert.match(page, /if \(form\.processing\) \{/);
    assert.match(page, /disabled=\{\s*form\.processing\s*\|\|/);
    assert.match(page, /preserveState: true/);
    assert.match(page, /preserveScroll: true/);
});

void test('elapsed-time updates clean up and restart with each analysis request', () => {
    assert.match(page, /useEffect\(\(\) => \{/);
    assert.match(page, /window\.setInterval/);
    assert.match(page, /window\.clearInterval/);
    assert.match(page, /onStart: \(\) => setElapsedSeconds\(0\)/);
    assert.match(page, /setElapsedSeconds\(Math\.floor\(\(Date\.now\(\) - startedAt\) \/ 1000\)\)/);
});

void test('waiting motion is scoped, responsive and reduced-motion safe', () => {
    assert.match(appStyles, /@import '\.\/growth-agent-experience\.css';/);
    assert.match(styles, /growth-agent-orbit-spin/);
    assert.match(styles, /@media \(max-width: 640px\)/);
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(styles, /animation: none !important/);
});

void test('frontend contract suite includes the Growth Agent waiting checks', () => {
    assert.ok(
        packageJson.scripts['test:frontend:contracts'].includes(
            'tests/Frontend/Growth/growth-agent-waiting-experience.test.mjs',
        ),
    );
});
