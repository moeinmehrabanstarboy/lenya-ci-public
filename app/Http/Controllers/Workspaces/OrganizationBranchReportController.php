<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Workspaces\BuildOrganizationBranchReport;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationBranchReportController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        BuildOrganizationBranchReport $buildReport,
    ): Response {
        $tenant = $currentTenant->require();
        $organization = $workspace->organization;

        abort_unless($organization, 422, 'Workspace has no organization.');

        $filters = $request->validate([
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'branch_ids' => ['sometimes', 'array', 'max:50'],
            'branch_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('organization_id', $organization->getKey()),
            ],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'per_page' => ['sometimes', 'integer', 'in:15,30,50'],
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

        return Inertia::render(
            'workspaces/branches/reports/index',
            $buildReport->execute($workspace, $request->user(), $filters),
        );
    }
}
