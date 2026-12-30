<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Financial\CloseFinancialAccountingPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceAccountingPeriodController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CloseFinancialAccountingPeriod $periods,
    ): Response {
        return Inertia::render(
            'workspaces/financial-periods/index',
            $periods->pageData($workspace, $request->user()),
        );
    }

    public function store(
        Request $request,
        Workspace $workspace,
        CloseFinancialAccountingPeriod $periods,
    ): RedirectResponse {
        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{16,100}$/'],
        ]);

        $periods->execute($workspace, $request->user(), $data);

        return redirect()
            ->route('workspaces.financial-periods.index', $workspace)
            ->with('success', 'دوره حسابداری با Snapshot تغییرناپذیر بسته شد.');
    }
}
