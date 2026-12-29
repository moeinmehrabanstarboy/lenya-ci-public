<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\FixedAssetEvent;
use App\Models\Workspace;
use App\Services\FixedAssets\WorkspaceFixedAssetService;
use App\Services\Operations\BarcodeValue;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceFixedAssetController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());
        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $viewerBranchIds = $branchScope === null
            ? []
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('role', 'viewer')
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        $manageableBranchScope = $branchScope === null
            ? null
            : array_values(array_diff($branchScope, $viewerBranchIds));
        $canManageFinance = $authorization->canManage($workspace, $tenant, $request->user());
        $canManage = $canManageFinance
            && ($manageableBranchScope === null || $manageableBranchScope !== []);
        $search = trim((string) $request->query('search', ''));
        $categoryFilter = trim((string) $request->query('category', ''));
        $requestedStatus = trim((string) $request->query('status', ''));
        $statusFilter = in_array($requestedStatus, FixedAsset::STATUSES, true) ? $requestedStatus : null;
        $requestedBranch = trim((string) $request->query('branch_id', ''));
        $branchFilter = null;
        $unassignedBranchFilter = $requestedBranch === 'unassigned';
        $invalidBranchFilter = false;

        if ($requestedBranch !== '' && ! $unassignedBranchFilter) {
            $validatedBranchId = filter_var($requestedBranch, FILTER_VALIDATE_INT);
            if ($validatedBranchId === false || $validatedBranchId < 1) {
                $invalidBranchFilter = true;
            } else {
                $branchFilter = (int) $validatedBranchId;
                $validBranch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                    ->whereKey($branchFilter)
                    ->exists();
                $invalidBranchFilter = ! $validBranch;
            }
        }

        $assetsQuery = FixedAsset::query()
            ->with(['branch:id,name', 'custodian:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereIn('branch_id', $branchScope);
            })
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('asset_code', 'like', '%'.$search.'%')
                        ->orWhere('name', 'like', '%'.$search.'%')
                        ->orWhere('serial_number', 'like', '%'.$search.'%');
                });
            })
            ->when($categoryFilter !== '', fn ($query) => $query->where('category', $categoryFilter))
            ->when($statusFilter !== null, fn ($query) => $query->where('status', $statusFilter))
            ->when($branchFilter !== null, fn ($query) => $query->where('branch_id', $branchFilter))
            ->when($unassignedBranchFilter, fn ($query) => $query->whereNull('branch_id'))
            ->when($invalidBranchFilter, fn ($query) => $query->whereRaw('1 = 0'));

        $assets = $assetsQuery->orderByDesc('updated_at')->limit(200)->get()
            ->map(fn (FixedAsset $asset): array => [
                'id' => $asset->getKey(),
                'assetCode' => $asset->asset_code,
                'name' => $asset->name,
                'category' => $asset->category,
                'manufacturer' => $asset->manufacturer,
                'model' => $asset->model,
                'serialNumber' => $asset->serial_number,
                'acquiredOn' => $asset->acquired_on->toDateString(),
                'acquisitionCost' => $asset->acquisition_cost,
                'currency' => $asset->currency,
                'sourceReference' => $asset->source_reference,
                'canManage' => $canManageFinance
                    && ($manageableBranchScope === null
                        || ($asset->branch_id !== null && in_array((int) $asset->branch_id, $manageableBranchScope, true))),
                'branchId' => $asset->branch_id,
                'branchName' => $asset->branch?->name,
                'location' => $asset->location,
                'notes' => $asset->notes,
                'custodianUserId' => $asset->custodian_user_id,
                'custodianName' => $asset->custodian?->name,
                'status' => $asset->status,
                'disposedAt' => $asset->disposed_at?->toDateString(),
                'disposedReason' => $asset->disposed_reason,
                'revision' => $asset->revision,
            ])->values();

        $scopeQuery = FixedAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereIn('branch_id', $branchScope);
            });
        $statusCounts = (clone $scopeQuery)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $branches = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name']);

        $categories = FixedAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('category')
            ->distinct()
            ->pluck('category')
            ->values();

        $manageableBranches = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($manageableBranchScope !== null, fn ($query) => $query->whereIn('id', $manageableBranchScope))
            ->orderBy('name')
            ->get(['id', 'name']);

        $custodians = DB::table('tenant_user as tenant_members')
            ->join('workspace_user as workspace_members', function ($join): void {
                $join->on('workspace_members.tenant_id', '=', 'tenant_members.tenant_id')
                    ->on('workspace_members.user_id', '=', 'tenant_members.user_id');
            })
            ->join('users', 'users.id', '=', 'tenant_members.user_id')
            ->where('tenant_members.tenant_id', $tenant->getKey())
            ->where('tenant_members.status', 'active')
            ->where('workspace_members.workspace_id', $workspace->getKey())
            ->where('workspace_members.status', 'active')
            ->whereNull('users.disabled_at')
            ->when($manageableBranchScope !== null, function ($query) use ($manageableBranchScope, $tenant, $workspace): void {
                if ($manageableBranchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereExists(function ($memberships) use ($manageableBranchScope, $tenant, $workspace): void {
                    $memberships->selectRaw('1')
                        ->from('branch_memberships')
                        ->whereColumn('branch_memberships.tenant_id', 'tenant_members.tenant_id')
                        ->whereColumn('branch_memberships.user_id', 'tenant_members.user_id')
                        ->where('branch_memberships.tenant_id', $tenant->getKey())
                        ->where('branch_memberships.workspace_id', $workspace->getKey())
                        ->whereIn('branch_memberships.branch_id', $manageableBranchScope)
                        ->where('branch_memberships.status', 'active');
                });
            })
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->unique('id')
            ->values();

        $recentEvents = FixedAssetEvent::query()
            ->with(['asset:id,asset_code,name', 'actor:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }
                $query->whereHas('asset', fn ($assetQuery) => $assetQuery->whereIn('branch_id', $branchScope));
            })
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (FixedAssetEvent $event): array => [
                'id' => $event->getKey(),
                'assetCode' => $event->asset?->asset_code,
                'assetName' => $event->asset?->name,
                'type' => $event->event_type,
                'fromStatus' => $event->from_status,
                'toStatus' => $event->to_status,
                'reason' => $event->payload['reason'] ?? null,
                'actor' => $event->actor?->name,
                'createdAt' => $event->created_at?->toIso8601String(),
            ]);

        return Inertia::render('workspaces/fixed-assets/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'defaultCurrency' => $workspace->organization?->currency ?? 'USD',
            ],
            'assets' => $assets,
            'statusCounts' => [
                'active' => (int) ($statusCounts['active'] ?? 0),
                'idle' => (int) ($statusCounts['idle'] ?? 0),
                'maintenance' => (int) ($statusCounts['maintenance'] ?? 0),
                'disposed' => (int) ($statusCounts['disposed'] ?? 0),
            ],
            'branches' => $branches,
            'manageableBranches' => $manageableBranches,
            'categories' => $categories,
            'filters' => [
                'category' => $categoryFilter,
                'branchId' => $unassignedBranchFilter ? 'unassigned' : ($branchFilter ? (string) $branchFilter : ''),
                'status' => $statusFilter ?? '',
            ],
            'custodians' => $custodians,
            'recentEvents' => $recentEvents,
            'search' => $search,
            'canManage' => $canManage,
            'canManageWorkspaceWide' => $branchScope === null && $canManage,
        ]);
    }

    public function resolveScan(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): JsonResponse {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());

        $data = $request->validate([
            'value' => ['required', 'string', 'max:512'],
        ]);

        $rawValue = trim((string) $data['value']);
        $value = $rawValue;
        $prefix = 'LENYA-ASSET:';
        if (str_starts_with(strtoupper($value), $prefix)) {
            $value = substr($value, strlen($prefix));
        }

        if ($value === '' || mb_strlen($value) > 512) {
            return response()->json(['status' => 'unknown']);
        }

        $gs1 = [];
        $isGs1 = BarcodeValue::looksLikeGs1($value);
        if ($isGs1) {
            try {
                $gs1 = BarcodeValue::parseGs1($value);
            } catch (ValidationException) {
                return response()->json(['status' => 'unknown']);
            }
        }

        // GS1 asset identities supported here:
        // 8002 = mobile equipment identifier, 8003 = GRAI,
        // 8004 = GIAI. Other AI values are descriptive/traceability fields,
        // not an asset identity, and must not be used to guess an asset.
        $identifierValues = [$value];
        foreach (['8004', '8003', '8002'] as $ai) {
            $identifier = $gs1[$ai] ?? null;
            if (is_string($identifier) && $identifier !== '') {
                $identifierValues[] = $identifier;
            }
        }
        $identifierValues = array_values(array_unique($identifierValues));
        $assetCodeValues = array_values(array_unique(array_map(
            static fn (string $identifier): string => strtoupper($identifier),
            $identifierValues,
        )));

        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $scopedQuery = function () use ($tenant, $workspace, $branchScope) {
            return FixedAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, function ($query) use ($branchScope): void {
                    if ($branchScope === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereIn('branch_id', $branchScope);
                });
        };

        // Asset codes are normalized to uppercase. Serial-number comparisons
        // are exact in PHP so a case-insensitive database collation cannot
        // silently resolve a different physical unit.
        $assetCodeMatches = $scopedQuery()
            ->whereIn('asset_code', $assetCodeValues)
            ->limit(3)
            ->get(['id', 'asset_code', 'name', 'status', 'branch_id'])
            ->filter(fn (FixedAsset $asset): bool =>
                in_array(strtoupper((string) $asset->asset_code), $assetCodeValues, true)
            );

        $serialMatches = $scopedQuery()
            ->whereIn('serial_number', $identifierValues)
            ->orderBy('id')
            // MySQL collations may return case variants. Fetch all indexed
            // candidates before the strict PHP comparison below; a limit here
            // could hide the exact match behind non-identical variants.
            ->get(['id', 'asset_code', 'name', 'status', 'branch_id', 'serial_number'])
            ->filter(fn (FixedAsset $asset): bool =>
                in_array((string) $asset->serial_number, $identifierValues, true)
            );

        $matches = $assetCodeMatches
            ->concat($serialMatches)
            ->unique(static fn (FixedAsset $asset): int => (int) $asset->getKey())
            ->values();

        if ($matches->count() > 1) {
            return response()->json(['status' => 'ambiguous']);
        }

        $asset = $matches->first();
        if (! $asset) {
            return response()->json(['status' => 'unknown']);
        }

        return response()->json([
            'status' => 'matched',
            'product' => [
                'id' => (int) $asset->getKey(),
                'name' => (string) $asset->name,
                'sku' => (string) $asset->asset_code,
                'type' => 'fixed_asset',
                'unit' => 'دارایی',
                'barcode' => (string) $asset->asset_code,
                'asset_code' => (string) $asset->asset_code,
                'asset_status' => (string) $asset->status,
                'scanned_value' => $rawValue,
                'gs1' => $gs1,
            ],
        ]);
    }


    public function store(Request $request, Workspace $workspace, WorkspaceFixedAssetService $assets): RedirectResponse
    {
        $validated = $request->validate([
            'asset_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'acquired_on' => ['required', 'date_format:Y-m-d'],
            'acquisition_cost' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'source_reference' => ['nullable', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'location' => ['nullable', 'string', 'max:160'],
            'custodian_user_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $asset = $assets->create($workspace, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-created')->with('created_fixed_asset_id', $asset->getKey());
    }

    public function update(
        Request $request,
        Workspace $workspace,
        FixedAsset $asset,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'manufacturer' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'serial_number' => ['sometimes', 'nullable', 'string', 'max:120'],
            'source_reference' => ['sometimes', 'nullable', 'string', 'max:150'],
            'location' => ['sometimes', 'nullable', 'string', 'max:160'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $assets->update($workspace, $asset, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-updated');
    }

    public function transfer(
        Request $request,
        Workspace $workspace,
        FixedAsset $asset,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'branch_id' => ['present', 'nullable', 'integer', 'min:1'],
            'location' => ['nullable', 'string', 'max:160'],
            'custodian_user_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $assets->transfer($workspace, $asset, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-transferred');
    }

    public function transition(
        Request $request,
        Workspace $workspace,
        FixedAsset $asset,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'to_status' => ['required', 'string', 'in:active,idle,maintenance,disposed'],
            'reason' => ['required', 'string', 'max:500'],
            'disposed_at' => ['required_if:to_status,disposed', 'nullable', 'date_format:Y-m-d'],
        ]);

        $assets->transition($workspace, $asset, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-status-updated');
    }
}
