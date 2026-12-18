import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('platform article routes expose a public journal and protect all publishing operations', () => {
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
            "Route::get('/articles/{slug}', [PublicArticleController::class, 'show'])",
        ),
    );
    assert.ok(
        routes.includes(
            "->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])",
        ),
    );
    assert.ok(
        routes.includes("PlatformArticleAdminController::class, 'store'"),
    );
    assert.ok(
        routes.includes(
            "PlatformArticleAdminController::class, 'updateStatus'",
        ),
    );
    assert.ok(
        adminController.includes("'cover_image' => ['nullable', 'image'"),
    );
    assert.ok(
        adminController.includes(
            "storePublicly('platform-articles', 'public')",
        ),
    );
    assert.ok(publicController.includes('Str::markdown($article->body'));
    assert.ok(publicController.includes("'html_input' => 'strip'"));
    assert.ok(publicController.includes("'allow_unsafe_links' => false"));
    assert.ok(publicController.includes('->published()'));
});

void test('platform articles have a persistent publication state and safe media metadata', () => {
    const migration = read(
        'database/migrations/2026_12_18_234000_create_platform_articles_table.php',
    );
    const model = read('app/Models/PlatformArticle.php');

    assert.ok(migration.includes("Schema::create('platform_articles'"));
    assert.ok(migration.includes("$table->string('slug', 190)->unique()"));
    assert.ok(migration.includes("$table->longText('body')"));
    assert.ok(
        migration.includes(
            "$table->foreignId('author_id')->constrained('users')->restrictOnDelete()",
        ),
    );
    assert.ok(model.includes('function scopePublished'));
    assert.ok(model.includes('function getCoverImageUrlAttribute'));
    assert.ok(model.includes('function getReadingMinutesAttribute'));
});

void test('admin editorial studio offers draft/publish, cover, featured, metadata and live preview controls', () => {
    const editor = read('resources/js/pages/admin/growth/articles/index.tsx');
    const listing = read('resources/js/pages/articles/index.tsx');
    const show = read('resources/js/pages/articles/show.tsx');
    const layout = read('resources/js/layouts/public-article-layout.tsx');
    const bootstrap = read('resources/js/app.tsx');

    for (const phrase of [
        'عنوان مقاله',
        'خلاصه مقاله',
        'متن مقاله',
        'تصویر جلد',
        'برچسب‌ها',
        'نمایش در بخش مقاله منتخب',
        'انتشار عمومی مقاله',
        'پیش‌نمایش زنده',
    ]) {
        assert.ok(editor.includes(phrase), phrase);
    }
    assert.ok(
        editor.includes("form.patch('/admin/growth/articles/' + editingId"),
    );
    assert.ok(editor.includes("form.post('/admin/growth/articles'"));
    assert.ok(editor.includes('router.patch('));
    assert.ok(listing.includes("href={'/articles/' + article.slug}"));
    assert.ok(show.includes('dangerouslySetInnerHTML'));
    assert.ok(layout.includes('مجله لنیا'));
    assert.ok(bootstrap.includes("name.startsWith('articles/')"));
});

void test('admin article navigation is shown only to platform admins and no sidebar prefetch animates on hover', () => {
    const nav = read('resources/js/components/app-workspace-navigation.tsx');
    const appContent = read('resources/js/components/app-content.tsx');
    const missionPage = read('resources/js/pages/admin/missions/index.tsx');
    const usersPage = read('resources/js/pages/admin/missions/users.tsx');
    const userPage = read('resources/js/pages/admin/missions/user.tsx');

    assert.ok(nav.includes('growth.isPlatformAdmin &&'));
    assert.ok(nav.includes("'/admin/growth/articles'"));
    assert.ok(nav.includes('پنل مدیریت لنیا'));
    assert.doesNotMatch(nav, /prefetch=/);
    assert.ok(appContent.includes('visitMeta.prefetch === true'));
    assert.doesNotMatch(missionPage, /AppLayout/);
    assert.doesNotMatch(usersPage, /AppLayout/);
    assert.doesNotMatch(userPage, /AppLayout/);
});
