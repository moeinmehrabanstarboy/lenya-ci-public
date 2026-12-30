import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('platform article routes expose a public journal and protect editorial/media operations', () => {
    const routes = read('routes/growth.php');
    const adminController = read(
        'app/Http/Controllers/Growth/PlatformArticleAdminController.php',
    );
    const publicController = read(
        'app/Http/Controllers/Growth/PublicArticleController.php',
    );

    assert.ok(
        routes.includes(
            "Route::get('/articles', [PublicArticleController::class, 'index'])",
        ),
    );
    assert.ok(
        routes.includes(
            "Route::get('/articles/{slug}/cover', [PublicArticleController::class, 'legacyCover'])",
        ),
    );
    assert.ok(
        routes.includes(
            "Route::get('/articles/{slug}', [PublicArticleController::class, 'show'])",
        ),
    );
    assert.ok(
        routes.includes(
            "->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])",
        ),
    );
    for (const route of [
        "PlatformArticleAdminController::class, 'store'",
        "PlatformArticleAdminController::class, 'uploadMedia'",
        "PlatformArticleAdminController::class, 'updateStatus'",
        "PlatformArticleAdminController::class, 'revisions'",
        "PlatformArticleAdminController::class, 'restoreRevision'",
    ]) {
        assert.ok(routes.includes(route), route);
    }
    assert.ok(adminController.includes("storeAs('growth/media'"));
    assert.ok(adminController.includes("'disk' => 'local'"));
    assert.ok(adminController.includes("'cover_media_asset_id'"));
    assert.ok(adminController.includes("'seo_title'"));
    assert.ok(adminController.includes("'scheduled_at'"));
    assert.ok(
        adminController.includes('PlatformArticleRevision::query()->create'),
    );
    assert.ok(adminController.includes('$revision->mediaAssets()->sync'));
    assert.ok(adminController.includes("->whereIn('mime_type'"));
    assert.ok(publicController.includes('Str::markdown($article->body'));
    assert.ok(publicController.includes("'html_input' => 'strip'"));
    assert.ok(publicController.includes("'allow_unsafe_links' => false"));
    assert.ok(publicController.includes('function legacyCover'));
});

void test('platform article migrations include private cover references, SEO, scheduled publishing and revision history', () => {
    const migration = read(
        'database/migrations/2026_12_18_234000_create_platform_articles_table.php',
    );
    const extension = read(
        'database/migrations/2026_12_18_235100_extend_platform_articles_editorial_features.php',
    );
    const model = read('app/Models/PlatformArticle.php');
    const revision = read('app/Models/PlatformArticleRevision.php');
    const console = read('routes/console.php');

    assert.ok(migration.includes("Schema::create('platform_articles'"));
    assert.ok(migration.includes("$table->string('slug', 190)->unique()"));
    assert.ok(migration.includes("$table->longText('body')"));
    assert.ok(
        migration.includes(
            "$table->foreignId('author_id')->constrained('users')->restrictOnDelete()",
        ),
    );
    for (const field of [
        'cover_media_asset_id',
        'cover_alt_text',
        'cover_caption',
        'seo_title',
        'seo_description',
        'social_title',
        'social_description',
        'canonical_url',
        'scheduled_at',
    ]) {
        assert.ok(extension.includes("'" + field + "'"), field);
    }
    assert.ok(
        extension.includes("Schema::create('platform_article_revisions'"),
    );
    assert.ok(
        extension.includes("Schema::create('platform_article_revision_media'"),
    );
    assert.ok(model.includes('function scopePublished'));
    assert.ok(model.includes('function getCoverImageUrlAttribute'));
    assert.ok(model.includes('function getCoverImageAltAttribute'));
    assert.ok(model.includes("'/admin/growth/media/'"));
    assert.ok(model.includes("'/growth/media/'"));
    assert.ok(revision.includes('function article'));
    assert.ok(revision.includes('function mediaAssets'));
    assert.ok(
        console.includes("Artisan::command('articles:publish-scheduled'"),
    );
    assert.ok(
        console.includes("Schedule::command('articles:publish-scheduled')"),
    );
});

void test('private article images are public only while referenced by published content and protected from retention pruning', () => {
    const media = read('app/Http/Controllers/Growth/GrowthMediaController.php');
    const pruner = read('app/Console/Commands/PruneGrowthMediaAssets.php');
    const tests = read('tests/Feature/Growth/PlatformArticlesTest.php');

    assert.ok(media.includes('function isPublishedReference'));
    assert.ok(media.includes('function isReferencedByAnyArticle'));
    assert.ok(
        /abort_if\(\s*\$isPublishedReference\s*\|\|\s*\$isArticleReference,\s*409/s.test(
            media,
        ),
    );
    assert.ok(pruner.includes('use App\\Models\\PlatformArticle;'));
    assert.ok(pruner.includes("->where('cover_media_asset_id', $asset->id)"));
    assert.ok(tests.includes('test_article_cover_upload_uses_private_media'));
    assert.ok(
        tests.includes(
            'test_legacy_cover_images_are_streamed_without_a_public_storage_symlink',
        ),
    );
    assert.ok(tests.includes('platform_article_revision_media'));
});

void test('editorial studio offers rich writing, media, SEO, scheduling and revision tools', () => {
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');
    const listing = read('resources/js/pages/articles/index.tsx');
    const show = read('resources/js/pages/articles/show.tsx');
    const layout = read('resources/js/layouts/public-article-layout.tsx');
    const bootstrap = read('resources/js/app.tsx');

    const normalizedEditor = editor.replace(/\s+/g, ' ');
    for (const phrase of [
        'عنوان مقاله',
        'خلاصه مقاله',
        'متن مقاله',
        'تصویر شاخص مقاله',
        'کتابخانه خصوصی رسانه',
        'متن جایگزین تصویر (Alt)',
        'زیرنویس تصویر',
        'بهینه‌سازی موتور جست‌وجو و اشتراک‌گذاری',
        'عنوان SEO',
        'توضیح SEO',
        'canonical',
        'زمان‌بندی انتشار',
        'تاریخچه نسخه‌ها',
        'بازیابی',
    ]) {
        assert.ok(normalizedEditor.includes(phrase), phrase);
    }
    for (const toolbar of [
        'insertMarkdown',
        'uploadImage',
        'loadRevisions',
        'restoreRevision',
    ]) {
        assert.ok(editor.includes(toolbar), toolbar);
    }
    assert.ok(editor.includes("'/admin/growth/articles/media'"));
    assert.ok(
        editor.includes("form.patch('/admin/growth/articles/' + editingId"),
    );
    assert.ok(editor.includes("form.post('/admin/growth/articles'"));
    assert.ok(editor.includes("status === 'scheduled'"));
    assert.ok(listing.includes('cover_image_alt'));
    assert.ok(listing.includes('cover_caption'));
    assert.ok(show.includes('property="og:title"'));
    assert.ok(show.includes('cover_image_absolute_url'));
    assert.ok(show.includes('property="og:image:alt"'));
    assert.ok(show.includes('twitter:card'));
    assert.ok(show.includes('rel="canonical"'));
    assert.ok(show.includes('dangerouslySetInnerHTML'));
    assert.ok(layout.includes('مجله لنیا'));
    assert.ok(bootstrap.includes("name.startsWith('articles/')"));
});

void test('editorial studio supports image paste/drop, media reuse, editorial readiness, filtering and duplication', () => {
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');
    const adminController = read(
        'app/Http/Controllers/Growth/PlatformArticleAdminController.php',
    );
    const media = read('app/Http/Controllers/Growth/GrowthMediaController.php');
    const publicListing = read('resources/js/pages/articles/index.tsx');
    const publicShow = read('resources/js/pages/articles/show.tsx');

    for (const feature of [
        'onPaste=',
        'onDrop=',
        'uploadInlineFiles',
        'insertLibraryImage',
        'کتابخانه تصاویر',
        'چک‌لیست',
        'آمادگی انتشار',
        'پیش‌نمایش نتیجه جست‌وجو',
        'applyArticleFilters',
        'duplicateArticle',
    ]) {
        assert.ok(editor.includes(feature), feature);
    }
    assert.ok(adminController.includes("->orWhere('slug'"));
    assert.ok(
        adminController.includes(
            "'filters' => ['search' => $search, 'status' => $status]",
        ),
    );
    assert.ok(
        media.includes("'Content-Disposition'") &&
            media.includes('lenya-media'),
    );
    assert.ok(media.includes('Schema::hasTable($landingPageTable)'));
    assert.ok(publicListing.includes('onError={() => setCoverFailed(true)}'));
    assert.ok(publicShow.includes('تصویر این مقاله در دسترس نیست.'));
});

void test('admin full-page article preview uses private media and disables indexing', () => {
    const routes = read('routes/growth.php');
    const controller = read(
        'app/Http/Controllers/Growth/PlatformArticleAdminController.php',
    );
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');
    const show = read('resources/js/pages/articles/show.tsx');
    const tests = read('tests/Feature/Growth/PlatformArticlesTest.php');

    assert.ok(
        routes.includes("PlatformArticleAdminController::class, 'preview'"),
    );
    assert.ok(
        controller.includes(
            "'/admin/growth/media/'.$article->cover_media_asset_id.'/preview'",
        ),
    );
    assert.ok(controller.includes("'isPreview' => true"));
    assert.ok(editor.includes("'/preview'"));
    assert.ok(editor.includes('پیش‌نمایش کامل'));
    assert.ok(show.includes('noindex,nofollow'));
    assert.ok(show.includes('پیش‌نمایش خصوصی'));
    assert.ok(show.includes('!isPreview && article.canonical_url'));
    assert.ok(tests.includes('test_admin_can_preview_a_private_draft'));
});

void test('draft autosave is debounced, visible and restricted to existing drafts', () => {
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');
    const controller = read(
        'app/Http/Controllers/Growth/PlatformArticleAdminController.php',
    );
    const routes = read('routes/growth.php');

    assert.ok(editor.includes("'/autosave'"));
    assert.ok(editor.includes('setTimeout(async () =>'));
    assert.ok(editor.includes("form.data.status !== 'draft'"));
    assert.ok(editor.includes('ذخیره خودکار'));
    assert.ok(
        editor.includes(
            'lastAutoSavedDraft.current = JSON.stringify(articleFormData)',
        ),
    );
    assert.ok(controller.includes('function autosaveDraft'));
    assert.ok(controller.includes("$lockedArticle->status === 'draft'"));
    assert.ok(
        routes.includes(
            "PlatformArticleAdminController::class, 'autosaveDraft'",
        ),
    );
});

void test('admin article navigation remains admin-only and sidebar hover does not trigger navigation loading', () => {
    const nav = read('resources/js/components/app-workspace-navigation.tsx');
    const locale = read('resources/js/lib/locale.ts');
    const appContent = read('resources/js/components/app-content.tsx');
    const missionPage = read('resources/js/pages/admin/missions/index.tsx');
    const usersPage = read('resources/js/pages/admin/missions/users.tsx');
    const userPage = read('resources/js/pages/admin/missions/user.tsx');

    assert.ok(nav.includes('growth.isPlatformAdmin &&'));
    assert.ok(nav.includes("'/admin/growth/articles'"));
    assert.ok(nav.includes("'navigation.adminPanel'"));
    assert.ok(locale.includes("'navigation.adminPanel': 'پنل مدیریت لنیا'"));
    assert.doesNotMatch(nav, /prefetch=/);
    assert.ok(appContent.includes('visitMeta.prefetch === true'));
    assert.doesNotMatch(missionPage, /AppLayout/);
    assert.doesNotMatch(usersPage, /AppLayout/);
    assert.doesNotMatch(userPage, /AppLayout/);
});

void test('article editor disclosure cards use smooth shared motion and stay inaccessible while closed', () => {
    const disclosure = read(
        'resources/js/components/workspaces/core/TaskDisclosure.tsx',
    );
    const styles = read('resources/css/app.css');

    assert.ok(disclosure.includes('lenya-task-disclosure__content'));
    assert.ok(disclosure.includes('inert={!isOpen}'));
    assert.ok(disclosure.includes('aria-hidden={!isOpen}'));
    assert.doesNotMatch(disclosure, /(?:^|\s)hidden=\{!isOpen\}/);
    assert.ok(styles.includes('var(--radix-collapsible-content-height)'));
    assert.ok(styles.includes('lenya-task-disclosure-open'));
    assert.ok(styles.includes('lenya-task-disclosure-close'));
    assert.ok(styles.includes('prefers-reduced-motion: reduce'));
});

void test('live article preview wraps long unbroken content and animates its disclosure', () => {
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');

    assert.ok(editor.includes('[overflow-wrap:anywhere]'));
    assert.ok(editor.includes('max-w-full'));
    assert.ok(editor.includes('CollapsibleContent'));
    assert.ok(editor.includes('inert={!previewOpen}'));
    assert.ok(editor.includes('lenya-task-disclosure__trigger'));
});

void test('the shared animated uploader replaces all established media and document selection surfaces', () => {
    const mediaComponent = read(
        'resources/js/components/media/media-dropzone.tsx',
    );
    const mediaStyles = read('resources/css/media-upload.css');
    const mediaLibrary = read(
        'resources/js/pages/admin/growth/media/index.tsx',
    );
    const branding = read('resources/js/pages/workspaces/branding/edit.tsx');
    const project = read('resources/js/pages/workspaces/projects/show.tsx');
    const campaigns = read(
        'resources/js/pages/admin/growth/campaigns/index.tsx',
    );
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');

    for (const [source, marker] of [
        [mediaLibrary, 'MediaDropzone'],
        [branding, 'MediaDropzone'],
        [project, 'MediaDropzone'],
        [campaigns, 'MediaDropzone'],
        [editor, 'MediaDropzone'],
    ])
        assert.ok(source.includes(marker));

    assert.ok(mediaComponent.includes('URL.createObjectURL'));
    assert.ok(mediaComponent.includes('URL.revokeObjectURL'));
    assert.ok(mediaComponent.includes('multiple'));
    assert.match(
        mediaStyles,
        /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/,
    );
    assert.ok(mediaStyles.includes('@keyframes media-upload-card-in'));
    assert.ok(editor.includes('uploadInlineFiles'));
    assert.ok(editor.includes('uploadCoverFile'));
});
