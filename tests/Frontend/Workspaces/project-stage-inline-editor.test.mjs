import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const page = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/projects/show.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

const keys = [
    'workspace.project.stageEdit.open',
    'workspace.project.stageEdit.formLabel',
    'workspace.project.stageEdit.immutableCode',
    'workspace.project.stageEdit.title',
    'workspace.project.stageEdit.parent',
    'workspace.project.stageEdit.weight',
    'workspace.project.stageEdit.budget',
    'workspace.project.stageEdit.plannedStart',
    'workspace.project.stageEdit.plannedFinish',
    'workspace.project.stageEdit.save',
    'workspace.project.stageEdit.cancel',
];

void test('project stage inline editor keeps its permission and persistence boundary', () => {
    const source = page.replace(/\s+/g, ' ');
    const editorStart = source.indexOf('{editingStageId === stage.id && (');
    const editorEnd = source.indexOf('</form>', editorStart);
    assert.notEqual(editorStart, -1, 'stage editor must remain present');
    assert.notEqual(editorEnd, -1, 'stage editor must remain a native form');
    const editor = source.slice(editorStart, editorEnd + '</form>'.length);

    assert.match(source, /props\.canManage && draftWbsRevision/);
    assert.match(source, /stage\.status === 'draft'/);
    assert.match(
        source,
        /stageEditForm\.patch\(projectBase \+ '\/stages\/' \+ editingStageId/,
    );
    assert.match(editor, /dir=\{direction\}/);
    assert.match(
        editor,
        /aria-label=\{translate\(\s*locale,\s*'workspace\.project\.stageEdit\.formLabel',?\s*\)\}/,
    );

    for (const key of keys.slice(2)) {
        assert.ok(editor.includes(`'${key}'`), `editor must use ${key}`);
    }

    assert.doesNotMatch(editor, /شناسه مرحله ثبت‌شده/);
    assert.doesNotMatch(editor, /عنوان مرحله/);
    assert.doesNotMatch(editor, /ثبت تغییرات/);
});

void test('project stage editor copy exists exactly once in all five locales', () => {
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


function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '\`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('project details workflow actions meet the 44px touch target', () => {
    assertSmallButtonsHave44pxTargets(page, 15, 'project details');
});
