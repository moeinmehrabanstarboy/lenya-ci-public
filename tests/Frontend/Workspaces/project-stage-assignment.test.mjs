import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    'resources/js/pages/workspaces/projects/show.tsx',
    'utf8',
);
const service = readFileSync(
    'app/Services/Projects/ProjectAccountingService.php',
    'utf8',
);
const controller = readFileSync(
    'app/Http/Controllers/Projects/ProjectAccountingController.php',
    'utf8',
);
const routes = readFileSync('routes/projects.php', 'utf8');
const audit = readFileSync('app/Services/Audit/RecordAuditEvent.php', 'utf8');
const migration = readFileSync(
    'database/migrations/2026_12_24_200000_create_project_accounting_stage_assignments_table.php',
    'utf8',
);
const locale = readFileSync('resources/js/lib/locale.ts', 'utf8');

void test('project stage assignment is independent from WBS editing and permission gated', () => {
    const source = page.replace(/\s+/g, ' ');
    assert.match(
        source,
        /props\.canManage && props\.stageAssignees\.length > 0/,
    );
    assert.ok(
        source.includes("projectBase + '/stages/' + stage.id + '/assignee'"),
    );
    assert.match(
        source,
        /assignee_user_id: value === '' \? null : Number\(value\)/,
    );
    assert.match(source, /aria-live="polite"/);
    assert.match(source, /workspace\.project\.stageAssignment\.saving/);
    assert.match(source, /workspace\.project\.stageAssignment\.failed/);
    assert.ok(routes.includes("name('stages.assignee.update')"));
    assert.match(controller, /public function assignStage\(/);
});

void test('assignees need active workspace membership, project view permission and branch access', () => {
    assert.match(service, /where\('memberships\.status', 'active'\)/);
    assert.match(service, /where\('tenant_members\.status', 'active'\)/);
    assert.match(service, /whereNull\('assignee\.disabled_at'\)/);
    assert.match(service, /'projects\.view'/);
    assert.match(service, /\$this->assertBranch\(/);
    assert.match(service, /projects\.stage\.assignment_changed/);
    assert.match(migration, /proj_stage_assignments_stage_fk/);
    assert.match(migration, /proj_stage_assignments_stage_unique/);
    assert.match(
        audit,
        /'projects\.stage\.assignment_changed' => 'project_accounting_stage'/,
    );
    assert.match(
        audit,
        /'projects\.stage\.assignment_changed' => \['from_user_id', 'to_user_id', 'role'\]/,
    );
});

void test('stage assignments carry forward to each cloned WBS revision', () => {
    assert.match(
        service,
        /sourceAssignment = DB::table\('project_accounting_stage_assignments'\)/,
    );
    assert.match(service, /'stage_id' => \$cloneId/);
});

void test('assignment strings and audit label exist exactly once in all five locales', () => {
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'activity.event.projects.stage.assignment_changed',
        'workspace.project.stageAssignment.label',
        'workspace.project.stageAssignment.unassigned',
        'workspace.project.stageAssignment.selectAria',
        'workspace.project.stageAssignment.saving',
        'workspace.project.stageAssignment.saved',
        'workspace.project.stageAssignment.failed',
    ];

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
