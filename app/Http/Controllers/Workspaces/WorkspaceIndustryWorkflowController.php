<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\IndustryWorkflowItem;
use App\Models\Workspace;
use App\Services\IndustryWorkflows\WorkspaceIndustryWorkflowService;
use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class WorkspaceIndustryWorkflowController extends Controller
{
    public function workspaceEntry(
        Request $request,
        Workspace $workspace,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $branchId = $service->workspaceEntryBranchId((int) $workspace->getKey(), $request->user());

        abort_unless($branchId !== null, 404);

        return to_route('workspaces.industry-workflows.show', [
            'workspace' => $workspace->getKey(),
            'branch' => $branchId,
        ]);
    }

    public function show(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): InertiaResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $recordTypes = array_keys($definition['record_types']);
        $statuses = array_values(array_unique(array_merge(
            ...array_map(
                static fn (array $record): array => array_keys($record['statuses']),
                array_values($definition['record_types']),
            ),
        )));
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'record_type' => ['nullable', 'string', Rule::in($recordTypes)],
            'status' => ['nullable', 'string', Rule::in($statuses)],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        return Inertia::render(
            'workspaces/industry-workflows/index',
            $service->pageData($workspace, $branch, $request->user(), $filters),
        );
    }

    public function report(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): InertiaResponse {
        return Inertia::render(
            'workspaces/industry-workflows/reports',
            $service->reportData($workspace, $branch, $request->user()),
        );
    }

    public function store(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $recordType = $request->input('record_type');

        if (! is_string($recordType) || ! isset($definition['record_types'][$recordType])) {
            throw ValidationException::withMessages([
                'record_type' => 'نوع پرونده برای این شغل معتبر نیست.',
            ]);
        }

        $validated = $request->validate([
            'record_type' => ['required', 'string'],
            ...IndustryWorkflowCatalog::createRules($definition['key'], $recordType),
        ]);

        $service->create($workspace, $branch, $request->user(), $validated);

        return back()->with('status', 'industry-workflow-created');
    }

    public function updateDetails(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            'details' => ['required', 'array'],
        ]);

        $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $validated['details'],
            (int) $validated['revision'],
            $validated['idempotency_key'],
        );

        return back()->with('status', 'industry-workflow-updated');
    }

    public function transition(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $validated = $request->validate([
            'to_status' => ['required', 'string', 'max:32'],
            'revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            'reason' => $definition['key'] === 'medical_practice'
                ? ['prohibited']
                : ['nullable', 'string', 'max:1000'],
        ]);

        $service->transition(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $validated['to_status'],
            (int) $validated['revision'],
            $validated['idempotency_key'],
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'industry-workflow-transitioned');
    }
}
