import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('shared media uploader supports batch selection, previews, drag-drop, feedback and cleanup', () => {
    const component = read('resources/js/components/media/media-upload-zone.tsx');
    const styles = read('resources/css/media-upload.css');

    for (const feature of [
        'multiple = false',
        'maxFiles = multiple ? 20 : 1',
        'onDrop={handleDrop}',
        'URL.createObjectURL',
        'URL.revokeObjectURL',
        'const stableFiles = useMemo(() => files, [fileSelectionKey])',
        'onFilesChange',
        'aria-label={title}',
        'aria-required={required}',
        'role="progressbar"',
        'onRetry',
    ]) {
        assert.ok(component.includes(feature), feature);
    }

    assert.ok(!component.includes('\n                required={required}'));
    assert.ok(styles.includes('.is-dragging'));
    assert.ok(styles.includes('@keyframes lenya-media-file-in'));
    assert.ok(styles.includes('@keyframes lenya-media-progress'));
    assert.ok(styles.includes('@media (prefers-reduced-motion: reduce)'));
});

void test('Growth, article, branding and project document uploads share the animated surface', () => {
    const library = read('resources/js/pages/admin/growth/media/index.tsx');
    const branding = read('resources/js/pages/workspaces/branding/edit.tsx');
    const articles = read('resources/js/pages/admin/growth/articles/index.tsx');
    const projects = read('resources/js/pages/workspaces/projects/show.tsx');

    assert.ok(library.includes('files: [] as File[]'));
    assert.ok(library.includes('multiple'));
    assert.ok(library.includes('maxFiles={20}'));
    assert.ok(library.includes('form.data.files.length === 0'));
    assert.ok(branding.includes('maxFiles={1}'));
    assert.ok(branding.includes('logoForm.data.file ? [logoForm.data.file] : []'));
    assert.ok(articles.includes('maxFiles={20}'));
    assert.ok(articles.includes('maxFiles={1}'));
    assert.ok(articles.includes("payload.append('files[]', file)"));
    assert.ok(projects.includes('project-document-upload'));
    assert.ok(projects.includes('maxSizeBytes={20 * 1024 * 1024}'));
});

void test('multi-file controllers enforce per-file type, size, shared quota and atomic rollback boundaries', () => {
    const libraryController = read('app/Http/Controllers/Growth/GrowthMediaController.php');
    const articleController = read('app/Http/Controllers/Growth/PlatformArticleAdminController.php');
    const quota = read('app/Services/Storage/ServerUploadQuota.php');
    const libraryTests = read('tests/Feature/Growth/GrowthMediaLibraryTest.php');
    const articleTests = read('tests/Feature/Growth/PlatformArticlesTest.php');

    assert.ok(libraryController.includes("'files' => ['required_without:file', 'array', 'min:1', 'max:20']"));
    assert.ok(libraryController.includes("'files.*' => ["));
    assert.ok(libraryController.includes('$uploadQuota->assertCanStore($fileSize, $errorKey)'));
    assert.ok(libraryController.includes("Storage::disk('local')->delete($storedPaths)"));
    assert.ok(articleController.includes("'files.*' => ['image'"));
    assert.ok(articleController.includes('ServerUploadQuota $uploadQuota'));
    assert.ok(articleController.includes('$uploadQuota->assertCanStore($fileSize, $errorKey)'));
    assert.ok(quota.includes("string $errorKey = 'file'"));
    assert.ok(libraryTests.includes('test_growth_admin_can_upload_multiple_private_media_files_in_one_batch'));
    assert.ok(libraryTests.includes('test_growth_media_batch_rolls_back_all_files_when_shared_quota_is_exceeded'));
    assert.ok(articleTests.includes('test_article_inline_media_upload_accepts_a_batch_and_keeps_each_asset_private'));
    assert.ok(articleTests.includes('test_article_inline_media_batch_uses_shared_quota_and_rolls_back_partial_storage'));
});
