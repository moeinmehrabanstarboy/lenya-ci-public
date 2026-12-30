import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('shared media dropzone includes multiple selection, safe previews, animated feedback and reduced-motion support', () => {
    const component = read('resources/js/components/media/media-dropzone.tsx');
    const styles = read('resources/css/media-upload.css');
    for (const token of [
        'multiple = false',
        'maxFiles = 10',
        'onFilesChange',
        'onDrop',
        'role="group"',
        'isAccepted',
        'const candidates = multiple ? accepted : accepted.slice(0, 1)',
        'if (!multiple && accepted.length > 1)',
        'URL.createObjectURL',
        'URL.revokeObjectURL',
        'role="progressbar"',
        'aria-live="polite"',
    ]) {
        assert.ok(component.includes(token), token);
    }
    for (const token of [
        '@keyframes media-upload-queue-in',
        '@keyframes media-upload-card-in',
        '@keyframes media-upload-image-in',
    ]) {
        assert.ok(styles.includes(token), token);
    }
    assert.match(
        styles,
        /\.media-dropzone\[data-dragging\s*=\s*['"]?true['"]?\]/,
    );
    assert.match(
        styles,
        /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/,
    );
});

void test('Growth media library atomically stores a bounded multiple-file batch in private storage and accounts for its total quota', () => {
    const page = read('resources/js/pages/admin/growth/media/index.tsx');
    const controller = read(
        'app/Http/Controllers/Growth/GrowthMediaController.php',
    );
    const featureTests = read(
        'tests/Feature/Growth/GrowthMediaLibraryTest.php',
    );
    const campaigns = read(
        'resources/js/pages/admin/growth/campaigns/index.tsx',
    );
    const articleEditor = read(
        'resources/js/pages/admin/growth/articles/index.tsx',
    );
    const projectDocuments = read(
        'resources/js/pages/workspaces/projects/show.tsx',
    );
    assert.ok(page.includes('MediaDropzone'));
    assert.ok(campaigns.includes('MediaDropzone'));
    assert.ok(page.includes('files: [] as File[]'));
    assert.ok(page.includes("form.setData('files', files)"));
    assert.ok(controller.includes("'files.*'"));
    assert.ok(
        controller.includes(
            "'files' => ['nullable', 'array', 'min:1', 'max:10']",
        ),
    );
    assert.ok(controller.includes('$uploadQuota->assertCanStore($totalBytes)'));
    assert.ok(controller.includes("storeAs('growth/media'"));
    assert.ok(controller.includes("'disk' => 'local'"));
    assert.ok(controller.includes("'action' => 'media.asset_uploaded'"));
    assert.ok(
        controller.includes("Storage::disk('local')->delete($storedPaths)"),
    );
    assert.ok(controller.includes('$storedPaths = [];'));
    assert.ok(controller.includes('if ($storedPaths !== [])'));
    assert.ok(
        featureTests.includes(
            'test_growth_admin_can_upload_multiple_private_media_files_atomically',
        ),
    );
    assert.ok(
        articleEditor.includes('setPendingInlineFiles(supported.slice(index))'),
    );
    assert.ok(articleEditor.includes('setInlineUploadProgress'));
    assert.ok(articleEditor.includes('progress={inlineUploadProgress}'));
    assert.ok(projectDocuments.includes('multiple'));
    assert.ok(
        projectDocuments.includes(
            'setPendingDocumentFiles(files.slice(index))',
        ),
    );
    assert.ok(projectDocuments.includes('onFinish: () => resolve()'));
    assert.ok(campaigns.includes('multiple'));
    assert.ok(campaigns.includes('setPendingReceiptFiles(files.slice(index))'));
    assert.ok(campaigns.includes('onFinish: () => resolve()'));
    assert.ok(articleEditor.includes(': file.name;'));
    assert.ok(
        articleEditor.includes(
            'setPendingInlineFiles(supported.slice(index + 1))',
        ),
    );
});
