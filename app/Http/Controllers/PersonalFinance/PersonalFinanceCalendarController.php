<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialBudget;
use App\Models\LedgerEntry;
use App\Models\PersonalSavingGoal;
use App\Support\Financial\FinancialAccountAuthorization;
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
        [$month, $monthStart, $nextMonthStart] = $this->persianMonthBounds(
            $validated['month'] ?? null,
            $timezone,
        );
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
                'title' => $entry->description ?: match ($entry->type) {
                    'income' => 'دریافت درآمد',
                    'expense' => 'ثبت هزینه',
                    'transfer' => 'انتقال وجه',
                    'reversal' => 'برگشت تراکنش',
                    default => 'تراکنش مالی',
                },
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
                'title' => 'مهلت هدف: '.$goal->name,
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
                        'title' => 'شروع بودجه: '.$budget->name,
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
                        'title' => 'پایان بودجه: '.$budget->name,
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
    private function persianMonthBounds(
        ?string $requestedMonth,
        string $timezone,
    ): array {
        $calendar = \\IntlCalendar::createInstance(
            $timezone,
            'fa_IR@calendar=persian',
        );

        if (! $calendar instanceof \\IntlCalendar) {
            throw new \\RuntimeException('The PHP intl Persian calendar is required.');
        }

        if ($requestedMonth !== null) {
            [$year, $month] = array_map('intval', explode('-', $requestedMonth));
            $calendar->set(\\IntlCalendar::FIELD_YEAR, $year);
            $calendar->set(\\IntlCalendar::FIELD_MONTH, $month - 1);
            $calendar->set(\\IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        } else {
            $calendar->setTime(
                (float) CarbonImmutable::now($timezone)->getTimestamp() * 1000,
            );
        }

        $calendar->set(\\IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        $calendar->set(\\IntlCalendar::FIELD_HOUR_OF_DAY, 0);
        $calendar->set(\\IntlCalendar::FIELD_MINUTE, 0);
        $calendar->set(\\IntlCalendar::FIELD_SECOND, 0);
        $calendar->set(\\IntlCalendar::FIELD_MILLISECOND, 0);

        $year = $calendar->get(\\IntlCalendar::FIELD_YEAR);
        $month = $calendar->get(\\IntlCalendar::FIELD_MONTH) + 1;
        $monthStart = CarbonImmutable::createFromTimestamp(
            (int) floor($calendar->getTime() / 1000),
            $timezone,
        );

        $nextCalendar = clone $calendar;
        $nextCalendar->add(\\IntlCalendar::FIELD_MONTH, 1);
        $nextCalendar->set(\\IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        $nextCalendar->set(\\IntlCalendar::FIELD_HOUR_OF_DAY, 0);
        $nextCalendar->set(\\IntlCalendar::FIELD_MINUTE, 0);
        $nextCalendar->set(\\IntlCalendar::FIELD_SECOND, 0);
        $nextCalendar->set(\\IntlCalendar::FIELD_MILLISECOND, 0);

        $nextMonthStart = CarbonImmutable::createFromTimestamp(
            (int) floor($nextCalendar->getTime() / 1000),
            $timezone,
        );

        return [
            sprintf('%04d-%02d', $year, $month),
            $monthStart,
            $nextMonthStart,
        ];
    }

}
