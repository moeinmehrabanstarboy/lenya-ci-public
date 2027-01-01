import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(path, 'utf8');
const catalog = read('resources/js/components/ai/flame-avatar-catalog.ts');
const avatar = read('resources/js/components/ai/flame-living-avatar.tsx');
const adapter = read('resources/js/components/ai/flame-avatar-adapter.ts');
const settings = read('resources/js/pages/settings/avatar.tsx');
const settingsCss = read('resources/css/settings-avatar.css');
const controller = read('app/Http/Controllers/Settings/ProfileController.php');
const serverCatalog = read('app/Ai/Flame/FlameAvatarCatalog.php');
const request = read(
    'app/Http/Requests/Settings/FlameAvatarPreferenceRequest.php',
);
const migration = read(
    'database/migrations/2026_12_19_021000_add_flame_avatar_figure_to_users.php',
);

void test('the seven official Visi figures are available in the user avatar catalog', () => {
    for (const figure of [
        'keeper',
        'visitor',
        'sprout',
        'sentinel',
        'lantern',
        'flame',
        'warden',
    ]) {
        assert.match(catalog, new RegExp(`id: '${figure}'`));
        assert.match(serverCatalog, new RegExp(`'${figure}' =>`));
    }
    assert.match(catalog, /DEFAULT_FLAME_AVATAR/);
    assert.match(catalog, /normalizeFlameAvatarFigure/);
});

void test('the selected figure is persisted per user and validated against the server allow-list', () => {
    assert.match(migration, /flame_avatar_figure/);
    assert.match(migration, /default\('flame'\)/);
    assert.match(request, /Rule::in\(FlameAvatarCatalog::names\(\)\)/);
    assert.match(
        controller,
        /public function updateAvatar\(\s*FlameAvatarPreferenceRequest \$request/,
    );
    assert.match(controller, /'flame_avatar_figure' => \$avatar/);
    assert.match(
        controller,
        /FlameAvatarCatalog::requiredXp\(\$avatar,\s*\$profile\['levels'\]\)/,
    );
    assert.match(serverCatalog, /'warden' => 1400/);
});

void test('settings preview and every assistant surface use the same selected character', () => {
    assert.match(settings, /figure=\{draftAvatar\}/);
    assert.match(settings, /requiredXp/);
    assert.match(settings, /aria-disabled=\{locked\}/);
    assert.match(settings, /disabled=\{locked\}/);
    assert.match(settings, /router\.patch\(\s*['"]\/settings\/avatar/);
    assert.match(avatar, /usePage\(\)\.props/);
    assert.match(avatar, /normalizeFlameAvatarFigure/);
    assert.match(avatar, /setFigure\(selectedFigure\)/);
    assert.match(adapter, /this\.visi\.character\(\{ figure \}\)/);
    assert.match(settingsCss, /lenya-avatar-option\[data-selected='true'\]/);
});

void test('opening the chat adds a stronger tinted glass backdrop matched to the panel', () => {
    const chatCss = read(
        'resources/js/components/ai/assistant-floating-panel.css',
    );
    assert.match(chatCss, /backdrop-filter: blur\(28px\) saturate\(148%\)/);
    assert.match(chatCss, /radial-gradient\(\s*ellipse at 88% 76%/);
    assert.match(chatCss, /width: min\(100%, 760px\)/);
});

void test('avatar settings is reachable from account navigation and protected profile routes', () => {
    const userModel = read('app/Models/User.php');
    const settingsLayout = read('resources/js/layouts/settings/layout.tsx');
    const routes = read('routes/settings.php');

    assert.match(
        userModel,
        /Fillable\(\['name', 'email', 'password', 'flame_avatar_figure'\]\)/,
    );
    assert.match(settingsLayout, /title: 'settings\.nav\.avatar'/);
    assert.match(routes, /Route::get\('settings\/avatar'/);
    assert.match(routes, /Route::patch\('settings\/avatar'/);
});

void test('avatar preview responds to its settings column width, not only the viewport width', () => {
    assert.match(settingsCss, /container-name:\s*avatar-settings/);
    assert.match(settingsCss, /container-type:\s*inline-size/);
    assert.match(
        settingsCss,
        /@container avatar-settings \(max-width: 46rem\)/,
    );
    assert.match(
        settingsCss,
        /@container avatar-settings \(min-width: 46\.01rem\)/,
    );
    assert.match(settingsCss, /grid-template-columns: minmax\(0, 1fr\)/);
    assert.match(settingsCss, /height: clamp\(210px, 56cqi, 310px\)/);
    assert.match(settingsCss, /flex-wrap: wrap/);
    assert.match(settingsCss, /width: min\(100%, 32rem\)/);
});
