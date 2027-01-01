import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('housekeeping task creation is a two-step, accessible flow', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    assert.match(page, /taskCreateStep/);
    assert.match(page, /aria-label="مراحل ثبت وظیفه"/);
    assert.match(page, /aria-current=\{\s*taskCreateStep === 1\s*\?\s*'step'/);
    assert.match(page, /aria-current=\{\s*taskCreateStep === 2\s*\?\s*'step'/);
    assert.match(page, /roomsAvailableForHousekeeping/);
    assert.match(page, /!taskTitle\.trim\(\)/);
    assert.match(page, /taskType ===\s*'maintenance'\s*&&/);
    assert.match(page, /setTaskCreateStep\(1\)/);
});

void test('housekeeping queue supports status, type and text filtering', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    assert.match(page, /filteredHousekeepingTasks/);
    assert.match(page, /housekeepingStatusFilter/);
    assert.match(page, /housekeepingTypeFilter/);
    assert.match(page, /housekeepingQuery/);
    assert.match(page, /aria-label="فیلتر وضعیت وظایف"/);
    assert.match(page, /aria-pressed=/);
    assert.match(page, /پاک‌کردن فیلترها/);
});

void test('housekeeping submenu exposes the current page and preserves scoped write endpoints', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const routes = read('routes/hospitality.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );

    assert.match(page, /aria-label="زیرمنوهای اقامتگاه"/);
    assert.match(
        page,
        /<TaskDisclosure\s+key=\{pageMode\}\s+title="ایجاد وظیفه خانه‌داری"/,
    );
    assert.match(page, /defaultOpen={pageMode === 'housekeeping'}/);
    assert.match(page, /hasHousekeepingValidationErrors = Boolean\(/);
    assert.match(
        page,
        /if \(!hasHousekeepingValidationErrors\)\s*\{\s*setTaskCreateStep\(1\);\s*\}/,
    );
    assert.match(
        page,
        /setHousekeepingQuery\(''\);[\s\S]*?\}, \[pageMode, hasHousekeepingValidationErrors\]\)/,
    );

    assert.match(
        page,
        /aria-current=\{\s*pageMode === 'housekeeping'\s*\?\s*'page'/,
    );
    assert.match(page, /post\(\s*'\/housekeeping\/tasks'/);
    assert.match(page, /router\.post\(base \+ path/);
    assert.match(routes, /Route::post\('\/housekeeping\/tasks'/);
    assert.match(
        routes,
        /Route::patch\('\/housekeeping\/tasks\/\{task\}\/assignee'/,
    );
    assert.match(
        routes,
        /Route::patch\('\/housekeeping\/tasks\/\{task\}\/status'/,
    );
    assert.match(controller, /'room_id' => \['required', 'integer', 'min:1'\]/);
    assert.match(controller, /'idempotency_key' => \['required'/);
});


void test('hospitality room type setup opts into the shared progressive form flow', () => {
    const disclosure = read(
        'resources/js/components/workspaces/core/TaskDisclosure.tsx',
    );
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const flow = read(
        'resources/js/components/workspaces/core/ProgressiveFormFlow.tsx',
    );

    assert.match(disclosure, /progressiveForm\\?: boolean/);
    assert.match(disclosure, /import ProgressiveFormFlow from '@\\/components\\/workspaces\\/core\\/ProgressiveFormFlow'/);
    assert.match(disclosure, /progressiveForm \? \([\\s\\S]*<ProgressiveFormFlow>\\{children\\}<\\/ProgressiveFormFlow>/);
    assert.match(page, /<TaskDisclosure\\s+progressiveForm\\s+title="تعریف نوع اتاق"/);
    assert.match(flow, /\}, \[fields, highestVisitedStep, activeStep\]\);/);
    assert.match(page, /<form\\s+onSubmit=\\{createRoomType\\}/);
    assert.match(page, /نام نوع اتاق[\\s\\S]*?ظرفیت نفر[\\s\\S]*?چیدمان تخت[\\s\\S]*?امکانات \\(با ویرگول جدا کنید\\)[\\s\\S]*?توضیحات/);
});

