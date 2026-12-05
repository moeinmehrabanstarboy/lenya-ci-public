<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PayrollComponent;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Payroll\PayrollAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspacePayrollComponentController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        $branchScope = $authorization->branchScope($workspace, $request->user(), 'payroll.view');
        $manageBranchScope = null;
        $canManage = false;

        try {
            $manageBranchScope = $authorization->branchScope($workspace, $request->user(), 'payroll.manage');
            $canManage = $manageBranchScope === null || $manageBranchScope !== [];
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            // Read-only payroll members can inspect active component definitions.
        }

        $components = PayrollComponent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->when($branchScope !== null, fn ($query) => $query->where(function ($scope) use ($branchScope): void {
                $scope->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
            }))
            ->with('branch:id,name')
            ->orderBy('display_order')
            ->orderBy('name')
            ->get([
                'id', 'tenant_id', 'workspace_id', 'branch_id', 'code', 'name',
                'line_type', 'default_amount', 'is_taxable', 'is_insurable',
                'is_active', 'display_order',
            ]);

        return Inertia::render('workspaces/payroll/components', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $canManage,
            'canManageWorkspaceScope' => $manageBranchScope === null && $canManage,
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
            'components' => $components->map(fn (PayrollComponent $component): array => [
                'id' => $component->getKey(),
                'code' => $component->code,
                'name' => $component->name,
                'lineType' => $component->line_type,
                'defaultAmount' => $component->default_amount,
                'isTaxable' => $component->is_taxable,
                'isInsurable' => $component->is_insurable,
                'branch' => $component->branch?->name,
            ])->values(),
        ]);
    }

    public function store(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $data = $this->validated($request, (int) $tenant->getKey(), (int) $workspace->getKey());
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $authorization->assertBranchAccess($workspace, $request->user(), 'payroll.manage', $branchId, true);

        $record = PayrollComponent::query()->create([
            ...$data,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchId,
            'created_by' => $request->user()->getKey(),
        ]);
        $audit->execute($tenant, $workspace, $request->user(), 'payroll.component.created', (int) $record->getKey(), [
            'code' => $record->code,
            'line_type' => $record->line_type,
            'branch_id' => $branchId,
        ]);

        return back()->with('success', 'مولفه حقوقی با موفقیت ثبت شد.');
    }

    public function update(
        Workspace $workspace,
        int $component,
        Request $request,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $record = PayrollComponent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($component)
            ->firstOrFail();
        $authorization->assertBranchAccess($workspace, $request->user(), 'payroll.manage', $record->branch_id === null ? null : (int) $record->branch_id, true);
        $data = $this->validated($request, (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $record->getKey());

        if (array_key_exists('branch_id', $data)) {
            $newBranchId = $data['branch_id'] === null ? null : (int) $data['branch_id'];
            $authorization->assertBranchAccess($workspace, $request->user(), 'payroll.manage', $newBranchId, true);
        }

        $record->fill($data)->save();
        $audit->execute($tenant, $workspace, $request->user(), 'payroll.component.updated', (int) $record->getKey(), [
            'code' => $record->code,
            'line_type' => $record->line_type,
            'branch_id' => $record->branch_id,
        ]);

        return back()->with('success', 'مولفه حقوقی به‌روزرسانی شد.');
    }

    public function destroy(
        Workspace $workspace,
        int $component,
        Request $request,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $record = PayrollComponent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($component)
            ->firstOrFail();
        $authorization->assertBranchAccess($workspace, $request->user(), 'payroll.manage', $record->branch_id === null ? null : (int) $record->branch_id, true);
        $record->forceFill(['is_active' => false])->save();
        $audit->execute($tenant, $workspace, $request->user(), 'payroll.component.deactivated', (int) $record->getKey(), [
            'code' => $record->code,
        ]);

        return back()->with('success', 'مولفه غیرفعال شد؛ سوابق فیش‌های صادرشده حفظ می‌شوند.');
    }

    private function validated(Request $request, int $tenantId, int $workspaceId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:48', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('payroll_components', 'code')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId))->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:140'],
            'line_type' => ['required', Rule::in(['earning', 'deduction'])],
            'default_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,4'],
            'is_taxable' => ['required', 'boolean'],
            'is_insurable' => ['required', 'boolean'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
    }
}
