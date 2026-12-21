<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialBudget;
use App\Models\LedgerEntry;
use App\Models\PersonalSavingGoal;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Calendar\LocaleCalendar;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceCalendarController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        LocaleCalendar $localeCalendar,
    ): Response {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');

        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\\d{4}-(0[1-9]|1[0-2])$/'],
        ]);
        $monthBounds = $localeCalendar->monthBoundsForKey(
            $validated['month'] ?? null,
            $timezone,
            CarbonImmutable::now($timezone),
            app()->getLocale(),
        );
        $month = $monthBounds['period'];
        $monthStart = $monthBounds['start'];
        $nextMonthStart = $monthBounds['end'];
        $monthEnd = $nextMonthStart->subDay();
        $startUtc = $monthStart->utc()->toDateTimeString();
        $endUtc = $nextMonthStart->utc()->toDateTimeString();

        $transactions = LedgerEntry::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('occurred_at', '>=', $startUtc)
            ->where('occurred_at', '<', $endUtc)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['id', 'type', 'amount', 'currency', 'description', 'occurred_at'])
            ->map(fn (LedgerEntry $entry): array => [
                'id' => 'transaction-'.$entry->getKey(),
                'date' => $entry->occurred_at->setTimezone($timezone)->toDateString(),
                'kind' => 'transaction',
                'type' => $entry->type,
                'title' => $entry->description,
                'labelKey' => $entry->description ? null : 'personalFinance.calendar.event.transaction.'.$entry->type,
                'amount' => (string) $entry->amount,
                'currency' => $entry->currency,
            ]);

        $goals = PersonalSavingGoal::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->whereNotNull('target_date')
            ->whereBetween('target_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->with('account:id,name,currency')
            ->orderBy('target_date')
            ->get()
            ->map(fn (PersonalSavingGoal $goal): array => [
                'id' => 'goal-'.$goal->getKey(),
                'date' => $goal->target_date->toDateString(),
                'kind' => 'goal',
                'type' => 'goal',
                'title' => $goal->name,
                'labelKey' => 'personalFinance.calendar.event.goalDeadline',
                'amount' => (string) $goal->target_amount,
                'currency' => $goal->account?->currency,
            ]);

        $budgets = FinancialBudget::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $monthEnd->toDateString())
            ->whereDate('ends_on', '>=', $monthStart->toDateString())
            ->with('category:id,name')
            ->orderBy('starts_on')
            ->get()
            ->flatMap(function (FinancialBudget $budget) use ($monthStart, $monthEnd): array {
                $events = [];

                if ($budget->starts_on->toDateString() >= $monthStart->toDateString()
                    && $budget->starts_on->toDateString() <= $monthEnd->toDateString()) {
                    $events[] = [
                        'id' => 'budget-start-'.$budget->getKey(),
                        'date' => $budget->starts_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget',
                        'title' => $budget->name,
                        'labelKey' => 'personalFinance.calendar.event.budgetStart',
                        'amount' => (string) $budget->target_amount,
                        'currency' => $budget->currency,
                    ];
                }

                if ($budget->ends_on->toDateString() >= $monthStart->toDateString()
                    && $budget->ends_on->toDateString() <= $monthEnd->toDateString()) {
                    $events[] = [
                        'id' => 'budget-end-'.$budget->getKey(),
                        'date' => $budget->ends_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget',
                        'title' => $budget->name,
                        'labelKey' => 'personalFinance.calendar.event.budgetEnd',
                        'amount' => (string) $budget->target_amount,
                        'currency' => $budget->currency,
                    ];
                }

                return $events;
            });

        return Inertia::render('verticals/personal-finance/calendar/index', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'month' => $month,
            'events' => $transactions->concat($goals)->concat($budgets)
                ->sortBy(fn (array $event): string => $event['date'].'|'.$event['id'])
                ->values(),
        ]);
    }

}
