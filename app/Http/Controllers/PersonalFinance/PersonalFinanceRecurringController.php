<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Services\Financial\PersonalFinanceRecurringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceRecurringController extends Controller
{
    public function index(Request $request, PersonalFinanceRecurringService $recurring): Response
    {
        return Inertia::render(
            'verticals/personal-finance/recurring/index',
            $recurring->pageData($request->user()),
        );
    }

    public function store(Request $request, PersonalFinanceRecurringService $recurring): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'cadence' => ['required', Rule::in(['weekly', 'biweekly', 'monthly', 'yearly'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['required', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone'],
            'financial_account_id' => ['nullable', 'integer', 'min:1'],
            'destination_account_id' => ['nullable', 'integer', 'min:1', 'different:financial_account_id'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $recurring->create($request->user(), $data);

        return back()->with('status', 'personal-finance-recurring-created')
            ->with('created_recurring_rule_id', $id);
    }

    public function update(
        Request $request,
        int $rule,
        PersonalFinanceRecurringService $recurring,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'cadence' => ['required', Rule::in(['weekly', 'biweekly', 'monthly', 'yearly'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['required', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone'],
            'financial_account_id' => ['nullable', 'integer', 'min:1'],
            'destination_account_id' => ['nullable', 'integer', 'min:1', 'different:financial_account_id'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $recurring->update(
            $request->user(),
            $rule,
            (int) $data['expected_revision'],
            $data,
        );

        return back()->with('status', 'personal-finance-recurring-updated');
    }

    public function preview(
        Request $request,
        int $rule,
        PersonalFinanceRecurringService $recurring,
    ): JsonResponse {
        return response()->json($recurring->preview($request->user(), $rule));
    }

    public function updateStatus(
        Request $request,
        int $rule,
        PersonalFinanceRecurringService $recurring,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['pause', 'resume', 'cancel'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $status = match ($data['action']) {
            'pause' => 'paused',
            'resume' => 'active',
            'cancel' => 'cancelled',
        };

        $recurring->updateStatus(
            $request->user(),
            $rule,
            (int) $data['expected_revision'],
            $status,
            $data['idempotency_key'],
            $data['reason'] ?? null,
        );

        return back()->with('status', 'personal-finance-recurring-status-updated');
    }

    public function updateAutomaticPosting(
        Request $request,
        int $rule,
        PersonalFinanceRecurringService $recurring,
    ): RedirectResponse {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'consent' => ['required', 'accepted'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $recurring->setAutomaticPosting(
            $request->user(),
            $rule,
            (bool) $data['enabled'],
            $data['idempotency_key'],
        );

        return back()->with(
            'status',
            $data['enabled']
                ? 'personal-finance-recurring-automatic-posting-enabled'
                : 'personal-finance-recurring-automatic-posting-disabled',
        );
    }

    public function markNotificationRead(
        Request $request,
        int $notification,
        PersonalFinanceRecurringService $recurring,
    ): RedirectResponse {
        $recurring->markNotificationRead($request->user(), $notification);

        return back()->with('status', 'personal-finance-recurring-notification-read');
    }

    public function reviewOccurrence(
        Request $request,
        int $rule,
        PersonalFinanceRecurringService $recurring,
    ): RedirectResponse {
        $data = $request->validate([
            'due_date' => ['required', 'date_format:Y-m-d'],
            'action' => ['required', Rule::in(['reviewed', 'skipped'])],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $recurring->reviewOccurrence(
            $request->user(),
            $rule,
            $data['due_date'],
            $data['action'],
            $data['idempotency_key'],
            $data['note'] ?? null,
        );

        return back()->with('status', 'personal-finance-recurring-occurrence-recorded')
            ->with('recurring_occurrence_id', $id);
    }
}
