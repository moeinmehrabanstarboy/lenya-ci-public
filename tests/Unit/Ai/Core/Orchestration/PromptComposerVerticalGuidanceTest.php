<?php

namespace Tests\Unit\Ai\Core\Orchestration;

use App\Ai\Core\Orchestration\PromptComposer;
use Tests\TestCase;

final class PromptComposerVerticalGuidanceTest extends TestCase
{
    public function test_system_prompt_guides_bounded_vertical_reads_without_weakening_privacy_or_approval_rules(): void
    {
        $messages = (new PromptComposer)->compose([], 'گزارش رزروها را نمایش بده.');
        $system = $messages[0]['content'];

        self::assertSame('system', $messages[0]['role']);
        self::assertStringContainsString('vertical.records.read', $system);
        self::assertStringContainsString('exact module and section combination', $system);
        self::assertStringContainsString('bounded sample', $system);
        self::assertStringContainsString('never ask the user for an internal numeric ID', $system);
        self::assertStringContainsString('Do not expose guest/player identities', $system);
        self::assertStringContainsString('A tool preview is not an approval', $system);
        self::assertStringContainsString('Never claim to have performed a business operation', $system);
        self::assertStringContainsString('source sample may be truncated', $system);
        self::assertStringContainsString('Use vertical overview tools for aggregate status', $system);
        self::assertStringContainsString('vertical.report.read when it is present in the current tool catalog', $system);
        self::assertStringContainsString('aggregate label/quantity values in breakdown and details', $system);
        self::assertStringContainsString('follow financial_note when describing those totals', $system);
        self::assertStringContainsString('at most 93 calendar days', $system);
        self::assertStringContainsString('opaque internal selectors such as party_id, table_id, area_id, station_id, selector_id, group_selector_id or revision', $system);
        self::assertStringContainsString('same default accessible branch', $system);
        self::assertStringContainsString('store.order.items.read', $system);
        self::assertStringContainsString('loyalty.overview.read', $system);
        self::assertStringContainsString('registered tool definitions supplied for this turn', $system);
        self::assertStringContainsString('payroll and HR', $system);
        self::assertStringContainsString('up to five distinct relevant read-only tool calls', $system);
        self::assertStringContainsString('request only one tool call per model response', $system);
        self::assertStringContainsString('not a bypass of tenant, workspace, branch, role, field-level privacy', $system);
        self::assertStringContainsString('not currently exposed to the assistant', $system);
        self::assertStringContainsString('integrations.webhook.delivery.summary.read', $system);
        self::assertStringContainsString('aggregate status counts for the last 30 days', $system);
        self::assertStringContainsString('Never use it to create, disable, rotate, retry or send a webhook', $system);
        self::assertStringContainsString('integrations.sms.delivery.summary.read', $system);
        self::assertStringContainsString('aggregate status counts for the last 30 days', $system);
        self::assertStringContainsString('Never use it to change consent, edit templates, configure providers or send messages', $system);
        self::assertStringContainsString('integrations.api_tokens.status.summary.read', $system);
        self::assertStringContainsString('active Workspace owner/admin users with operations.view', $system);
        self::assertStringContainsString('token names, prefixes, scopes, one-time secrets, hashes, IDs and creator details', $system);
        self::assertStringContainsString('Never use it to issue, reveal, rotate or revoke an API token', $system);
        self::assertStringContainsString('growth.dashboard.summary.read', $system);
        self::assertStringContainsString('only in a private conversation', $system);
        self::assertStringContainsString('never request it in a Workspace conversation', $system);
        self::assertStringContainsString('net attributed revenue/CAC by currency in minor units', $system);
        self::assertStringContainsString('maximum 93-day period', $system);
        self::assertStringContainsString('Never combine different currencies', $system);
        self::assertStringContainsString('Lead identities, contact information, private notes, visitor keys and conversion records are not exposed', $system);
        self::assertStringContainsString('workspace.branch.reports.read', $system);
        self::assertStringContainsString('limits the date range to 93 days', $system);
        self::assertStringContainsString('Branch managers see only their assigned branches', $system);
        self::assertStringContainsString('Financial aggregates appear only when finance.view is authorized', $system);
        self::assertStringContainsString('cannot create, edit, transfer or delete branches', $system);
        self::assertStringContainsString('store.reports.read', $system);
        self::assertStringContainsString('store.dashboard.summary.read or operations.dashboard.summary.read', $system);
        self::assertStringContainsString('Order and movement counts are limited to branches the current user can access', $system);
        self::assertStringContainsString('Recent entries exclude party/customer names, order totals, payment details, internal IDs and actor information', $system);
        self::assertStringContainsString('rejects ranges longer than 93 days', $system);
        self::assertStringContainsString('returns are not deducted', $system);
        self::assertStringContainsString('Never describe gross sales as net sales', $system);
        self::assertStringContainsString('cannot create orders, post sales, receive purchases or change inventory', $system);
        self::assertStringContainsString('hospitality.availability.read', $system);
        self::assertStringContainsString('limited to 31 nights', $system);
        self::assertStringContainsString('not a reservation or guarantee', $system);
        self::assertStringContainsString('hospitality.calendar.availability.read', $system);
        self::assertStringContainsString('at most 70 days', $system);
        self::assertStringContainsString('blocked_dates', $system);
        self::assertStringContainsString('restaurant.table.availability.read', $system);
        self::assertStringContainsString('The window is limited to 24 hours', $system);
        self::assertStringContainsString('table_id and selector_id are model-only', $system);
        self::assertStringContainsString('overlapping confirmed/arrived/seated reservations and active orders', $system);
        self::assertStringContainsString('gaming.station.availability.read', $system);
        self::assertStringContainsString('The window is limited to 24 hours and party size to 50', $system);
        self::assertStringContainsString('active session, assigned waitlist entry or overlapping confirmed/arrived/in_session reservation', $system);
        self::assertStringContainsString('station_id and selector_id are model-only', $system);
        self::assertStringContainsString('hospitality.reports.read', $system);
        self::assertStringContainsString('inclusive from/to dates no longer than 93 days', $system);
        self::assertStringContainsString('room operational-status counts, reservation-status counts, actual check-in/check-out counts and housekeeping-status counts', $system);
        self::assertStringContainsString('Never infer occupancy percentages, revenue, folio/deposit values', $system);
        self::assertStringContainsString('restaurant.reports.read', $system);
        self::assertStringContainsString('order status/channel counts, reservation-status counts, waitlist-status counts and current table-status counts', $system);
        self::assertStringContainsString('Never infer sales revenue, item popularity, order contents', $system);
        self::assertStringContainsString('employees section only when payroll.view and the matching employee branch scope are authorized', $system);
        self::assertStringContainsString('financial section only when finance.view is authorized', $system);
        self::assertStringContainsString('manufacturing.dashboard.summary.read', $system);
        self::assertStringContainsString('14-day aggregate capacity forecast', $system);
        self::assertStringContainsString('optional conversion-cost summary is available only when the domain service confirms finance.view', $system);
        self::assertStringContainsString('never describe aggregate center capacity as an order completion guarantee', $system);
        self::assertStringContainsString('direct costs, planned/actual conversion amounts and WIP quantity/unit-cost/value breakdowns', $system);
        self::assertStringContainsString('workspace.payroll.employees.read', $system);
        self::assertStringContainsString('workspace.payroll.employee.details.read', $system);
        self::assertStringContainsString('workspace.payroll.employee.slips.read', $system);
        self::assertStringContainsString('workspace.payroll.periods.read', $system);
        self::assertStringContainsString('workspace.payroll.finalized.report.read', $system);
        self::assertStringContainsString('it reuses the Payroll report page’s Decimal-safe grouping and includes posted corrections', $system);
        self::assertStringContainsString('This report requires payroll.compensation.view, respects exact branch scope, and keeps each currency separate', $system);
        self::assertStringContainsString('projects.dashboard.summary.read', $system);
        self::assertStringContainsString('branch-scoped project status distribution, overdue/ending-soon counts', $system);
        self::assertStringContainsString('The dashboard adds a lifetime budget/posted-income/posted-expense/profit summary grouped by currency only when finance.view is separately authorized', $system);
        self::assertStringContainsString('Without finance.view, financial_summary_by_currency is empty and no budget or transaction amount is returned', $system);
        self::assertStringContainsString('workspace.payroll.runs.read', $system);
        self::assertStringContainsString('optional gross, deductions, tax, insurance and net totals appear only when payroll.compensation.view is separately authorized', $system);
        self::assertStringContainsString('Keep every run/slip amount associated with its currency and never add unlike currencies', $system);
        self::assertStringContainsString('bounded pay-slip amounts, itemized earning/deduction lines, aggregate time totals and posted correction impacts', $system);
        self::assertStringContainsString('payroll.compensation.view', $system);
        self::assertStringContainsString('Contact details and birth date appear only with payroll.manage', $system);
        self::assertStringContainsString('a full national identity number, internal database IDs, payroll calculation snapshots and journal links are never returned', $system);
        self::assertStringContainsString('Every employee, contract, payslip and run read is rechecked against the active Tenant, Workspace and exact PayrollAuthorization branch scope', $system);
    }
}
