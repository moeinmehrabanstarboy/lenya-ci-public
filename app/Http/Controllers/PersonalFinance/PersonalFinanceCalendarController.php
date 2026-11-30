<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialBudget;
use App\Models\LedgerEntry;
use App\Models\PersonalSavingGoal;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $start = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $transactions = LedgerEntry::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereBetween('occurred_at', [$start, $end])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['id', 'type', 'amount', 'currency', 'description', 'occurred_at'])
            ->map(fn (LedgerEntry $entry): array => [
                'id' => 'transaction-'.$entry->getKey(),
                'date' => $entry->occurred_at->toDateString(),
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
            ->whereBetween('target_date', [$start->toDateString(), $end->toDateString()])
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
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('starts_on', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('ends_on', [$start->toDateString(), $end->toDateString()]);
            })
            ->with('category:id,name')
            ->orderBy('starts_on')
            ->get()
            ->flatMap(function (FinancialBudget $budget): array {
                return [
                    [
                        'id' => 'budget-start-'.$budget->getKey(),
                        'date' => $budget->starts_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget',
                        'title' => 'شروع بودجه: '.$budget->name,
                        'amount' => (string) $budget->target_amount,
                        'currency' => $budget->currency,
                    ],
                    [
                        'id' => 'budget-end-'.$budget->getKey(),
                        'date' => $budget->ends_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget',
                        'title' => 'پایان بودجه: '.$budget->name,
                        'amount' => (string) $budget->target_amount,
                        'currency' => $budget->currency,
                    ],
                ];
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
