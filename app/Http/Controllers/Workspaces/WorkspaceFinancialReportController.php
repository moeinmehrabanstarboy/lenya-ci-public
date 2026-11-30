<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceFinancialReportController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
    ): Response {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey()),
            ],
        ]);

        if (
            ! empty($filters['from'])
            && ! empty($filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        $report = $buildReport->execute(
            $workspace,
            $request->user(),
            $filters,
        );

        return Inertia::render('workspaces/financial-reports/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'defaultCurrency' => $workspace->organization?->currency,
            ],
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'branchId' => isset($filters['branch_id'])
                    ? (int) $filters['branch_id']
                    : null,
            ],
            'branches' => Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('name')
                ->get(['id', 'name']),
            ...$report,
        ]);
    }
}
