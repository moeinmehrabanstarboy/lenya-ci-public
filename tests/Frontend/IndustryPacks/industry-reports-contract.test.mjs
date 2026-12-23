import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');

const reportPage = read('resources/js/pages/workspaces/industry-workflows/reports.tsx');
const reportService = read('app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php');
const reportRoutes = read('routes/industry-workflows.php');
const reportController = read('app/Http/Controllers/Workspaces/WorkspaceIndustryWorkflowController.php');

await test('Insurance report renders branch-scoped aggregate policy and claim metrics', () => {
    assert.match(reportPage, /type InsuranceAnalytics = \{/);
    assert.match(reportPage, /insuranceAnalytics: InsuranceAnalytics \| null/);
    assert.match(reportPage, /وضعیت اداری نمایندگی بیمه/);
    assert.match(reportPage, /insuranceAnalytics\.totalPolicies/);
    assert.match(reportPage, /insuranceAnalytics\.totalClaims/);
    assert.match(reportPage, /reports\/insurance-evidence\.csv/);
    assert.match(reportService, /'insuranceAnalytics' => \$insuranceAnalytics/);
    assert.match(reportController, /exportInsuranceOperationalEvidence/);
    assert.match(reportRoutes, /workspaces\.industry-workflows\.insurance-evidence\.export/);
});

await test('Sports report renders branch-scoped membership, booking and attendance metrics', () => {
    assert.match(reportPage, /type SportsAnalytics = \{/);
    assert.match(reportPage, /sportsAnalytics: SportsAnalytics \| null/);
    assert.match(reportPage, /وضعیت عملیاتی مجموعه ورزشی/);
    assert.match(reportPage, /sportsAnalytics\.totalMemberships/);
    assert.match(reportPage, /sportsAnalytics\.totalBookings/);
    assert.match(reportPage, /sportsAnalytics\.totalAttendanceEntries/);
    assert.match(reportPage, /reports\/sports-evidence\.csv/);
    assert.match(reportService, /'sportsAnalytics' => \$sportsAnalytics/);
    assert.match(reportController, /exportSportsOperationalEvidence/);
    assert.match(reportRoutes, /workspaces\.industry-workflows\.sports-evidence\.export/);
});

await test('Insurance and Sports analytics do not surface sensitive operational source values', () => {
    assert.match(reportPage, /مبلغ حق بیمه و کارمزد، شناسه بیمه‌نامه و خسارت/);
    assert.match(reportPage, /شناسه اعضا، نام مربیان و محل رزرو/);
    assert.match(reportService, /where\('branch_id', \$lockedBranch->getKey\(\)\)/);
    assert.match(reportService, /details->insurer_quote_reference as insurer_quote_reference/);
    assert.match(reportService, /details->member_reference as member_reference/);
    assert.match(reportService, /details->attendance_result as attendance_result/);
    assert.match(reportController, /Cache-Control' => 'private, no-store'/);
    assert.match(reportController, /X-Content-Type-Options' => 'nosniff'/);
});
