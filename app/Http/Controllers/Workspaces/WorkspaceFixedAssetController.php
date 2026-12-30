<?php

namespace App\Http\Controllers\Workspaces;

use App\Models\FixedAssetStocktake;
use App\Models\FixedAssetStocktakeEvent;
use App\Models\FixedAssetStocktakeItem;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
            ->with(['branch:id,name', 'custodian:id,name', 'lastVerifier:id,name', 'lastVerificationCustodian:id,name'])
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
                'lastVerifiedAt' => $asset->last_verified_at?->toIso8601String(),
                'lastVerificationStatus' => $asset->last_verification_status,
                'lastVerificationCondition' => $asset->last_verification_condition,
                'lastVerificationLocation' => $asset->last_verification_location,
                'lastVerificationCustodianName' => $asset->lastVerificationCustodian?->name,
                'lastVerifiedBy' => $asset->lastVerifier?->name,
                'lastVerificationNote' => $asset->last_verification_note,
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
            ->filter(fn (FixedAsset $asset): bool => in_array(strtoupper((string) $asset->asset_code), $assetCodeValues, true)
            );

        $serialMatches = $scopedQuery()
            ->whereIn('serial_number', $identifierValues)
            ->orderBy('id')
            // MySQL collations may return case variants. Fetch all indexed
            // candidates before the strict PHP comparison below; a limit here
            // could hide the exact match behind non-identical variants.
            ->get(['id', 'asset_code', 'name', 'status', 'branch_id', 'serial_number'])
            ->filter(fn (FixedAsset $asset): bool => in_array((string) $asset->serial_number, $identifierValues, true)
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

    public function exportRegister(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): StreamedResponse {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());

        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $category = mb_substr(trim((string) $request->query('category', '')), 0, 100);
        $requestedStatus = trim((string) $request->query('status', ''));
        $status = in_array($requestedStatus, FixedAsset::STATUSES, true) ? $requestedStatus : null;
        $requestedBranch = trim((string) $request->query('branch_id', ''));
        $branchId = null;
        $unassigned = $requestedBranch === 'unassigned';
        $invalidBranch = false;

        if ($requestedBranch !== '' && ! $unassigned) {
            $validatedBranchId = filter_var($requestedBranch, FILTER_VALIDATE_INT);
            if ($validatedBranchId === false || $validatedBranchId < 1) {
                $invalidBranch = true;
            } else {
                $branchId = (int) $validatedBranchId;
                $validBranch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                    ->whereKey($branchId)
                    ->exists();
                $invalidBranch = ! $validBranch;
            }
        }

        $query = DB::table('fixed_assets as assets')
            ->where('assets.tenant_id', $tenant->getKey())
            ->where('assets.workspace_id', $workspace->getKey())
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'assets.branch_id')
                    ->on('branches.tenant_id', '=', 'assets.tenant_id')
                    ->on('branches.workspace_id', '=', 'assets.workspace_id');
            })
            ->leftJoin('users as custodians', 'custodians.id', '=', 'assets.custodian_user_id')
            ->when($branchScope !== null, function ($builder) use ($branchScope): void {
                if ($branchScope === []) {
                    $builder->whereRaw('1 = 0');

                    return;
                }

                $builder->whereIn('assets.branch_id', $branchScope);
            })
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $like = '%'.$search.'%';
                    $nested->where('assets.asset_code', 'like', $like)
                        ->orWhere('assets.name', 'like', $like)
                        ->orWhere('assets.serial_number', 'like', $like);
                });
            })
            ->when($category !== '', fn ($builder) => $builder->where('assets.category', $category))
            ->when($status !== null, fn ($builder) => $builder->where('assets.status', $status))
            ->when($branchId !== null, fn ($builder) => $builder->where('assets.branch_id', $branchId))
            ->when($unassigned, fn ($builder) => $builder->whereNull('assets.branch_id'))
            ->when($invalidBranch, fn ($builder) => $builder->whereRaw('1 = 0'));

        $rowCount = (clone $query)->count('assets.id');
        if ($rowCount > 25000) {
            abort(422, 'گزارش دفتر دارایی‌ها بیش از سقف ۲۵٬۰۰۰ ردیف است؛ فیلترها را محدودتر کنید.');
        }

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };

            $statusLabels = [
                'active' => 'فعال',
                'idle' => 'راکد',
                'maintenance' => 'در تعمیر',
                'disposed' => 'اسقاط‌شده',
            ];

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'شناسه دارایی',
                'نام دارایی',
                'دسته',
                'سازنده',
                'مدل',
                'شماره سریال',
                'تاریخ خرید',
                'شعبه',
                'محل نگهداری',
                'مسئول',
                'وضعیت',
                'تاریخ اسقاط',
                'آخرین زمان شمارش فیزیکی',
                'نتیجه آخرین شمارش',
                'وضعیت مشاهده‌شده',
                'محل مشاهده‌شده',
                'نسخه رکورد',
            ]);

            foreach ($query
                ->select([
                    'assets.asset_code',
                    'assets.name',
                    'assets.category',
                    'assets.manufacturer',
                    'assets.model',
                    'assets.serial_number',
                    'assets.acquired_on',
                    'branches.name as branch_name',
                    'assets.location',
                    'custodians.name as custodian_name',
                    'assets.status',
                    'assets.disposed_at',
                    'assets.last_verified_at',
                    'assets.last_verification_status',
                    'assets.last_verification_condition',
                    'assets.last_verification_location',
                    'assets.revision',
                ])
                ->orderBy('assets.asset_code')
                ->cursor() as $asset) {
                fputcsv($stream, [
                    $safe($asset->asset_code),
                    $safe($asset->name),
                    $safe($asset->category),
                    $safe($asset->manufacturer),
                    $safe($asset->model),
                    $safe($asset->serial_number),
                    $safe($asset->acquired_on),
                    $safe($asset->branch_name),
                    $safe($asset->location),
                    $safe($asset->custodian_name),
                    $safe($statusLabels[$asset->status] ?? $asset->status),
                    $safe($asset->disposed_at),
                    $safe($asset->last_verified_at),
                    $safe(match ($asset->last_verification_status) {
                        'found' => 'پیدا شد',
                        'missing' => 'پیدا نشد',
                        default => '',
                    }),
                    $safe(match ($asset->last_verification_condition) {
                        'good' => 'سالم',
                        'fair' => 'کارکرده',
                        'damaged' => 'آسیب‌دیده',
                        'maintenance' => 'نیازمند تعمیر',
                        default => '',
                    }),
                    $safe($asset->last_verification_location),
                    (int) $asset->revision,
                ]);
            }

            fclose($stream);
        }, 'fixed-asset-register.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }



    public function stocktakes(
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
        $branches = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($manageableBranchScope !== null, fn ($query) => $query->whereIn('id', $manageableBranchScope))
            ->orderBy('name')
            ->get(['id', 'name']);

        $stocktakes = FixedAssetStocktake::query()
            ->with(['branch:id,name', 'creator:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderByDesc('started_at')
            ->limit(100)
            ->get()
            ->map(static fn (FixedAssetStocktake $stocktake): array => [
                'id' => (int) $stocktake->getKey(),
                'title' => $stocktake->title,
                'branchId' => (int) $stocktake->branch_id,
                'branchName' => $stocktake->branch?->name,
                'status' => $stocktake->status,
                'assetCount' => (int) $stocktake->asset_count,
                'countedCount' => (int) $stocktake->counted_count,
                'foundCount' => (int) $stocktake->found_count,
                'missingCount' => (int) $stocktake->missing_count,
                'startedAt' => $stocktake->started_at?->toIso8601String(),
                'completedAt' => $stocktake->completed_at?->toIso8601String(),
                'createdBy' => $stocktake->creator?->name,
                'canManage' => $canManageFinance
                    && ($manageableBranchScope === null
                        || in_array((int) $stocktake->branch_id, $manageableBranchScope, true)),
            ])->values();

        return Inertia::render('workspaces/fixed-assets/stocktakes/index', [
            'workspace' => ['id' => (int) $workspace->getKey(), 'name' => (string) $workspace->name],
            'branches' => $branches->map(static fn (Branch $branch): array => [
                'id' => (int) $branch->getKey(),
                'name' => (string) $branch->name,
            ])->all(),
            'stocktakes' => $stocktakes->all(),
            'canCreate' => $canManageFinance && ($manageableBranchScope === null || $manageableBranchScope !== []),
        ]);
    }



    public function showStocktake(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());
        $session = FixedAssetStocktake::query()
            ->with(['branch:id,name', 'creator:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($stocktake->getKey())
            ->firstOrFail();
        $authorization->assertCanAccessBranch($workspace, $tenant, $request->user(), (int) $session->branch_id);

        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $viewer = $branchScope !== null && DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $session->branch_id)
            ->where('user_id', $request->user()->getKey())
            ->where('role', 'viewer')
            ->where('status', 'active')
            ->exists();
        $canManage = $authorization->canManage($workspace, $tenant, $request->user()) && ! $viewer;
        $custodiansQuery = DB::table('tenant_user as tenant_members')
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
            ->when($branchScope !== null, function ($query) use ($tenant, $workspace, $session): void {
                $query->whereExists(function ($memberships) use ($tenant, $workspace, $session): void {
                    $memberships->selectRaw('1')
                        ->from('branch_memberships')
                        ->whereColumn('branch_memberships.tenant_id', 'tenant_members.tenant_id')
                        ->whereColumn('branch_memberships.user_id', 'tenant_members.user_id')
                        ->where('branch_memberships.tenant_id', $tenant->getKey())
                        ->where('branch_memberships.workspace_id', $workspace->getKey())
                        ->where('branch_memberships.branch_id', $session->branch_id)
                        ->where('branch_memberships.status', 'active');
                });
            });
        $custodians = $custodiansQuery->orderBy('users.name')->get(['users.id', 'users.name'])
            ->map(static fn (object $user): array => ['id' => (int) $user->id, 'name' => (string) $user->name])
            ->all();

        $openDiscrepancyCount = FixedAssetStocktakeItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $session->getKey())
            ->where('resolution_status', 'open')
            ->count();

        $items = FixedAssetStocktakeItem::query()
            ->with(['counter:id,name', 'observedCustodian:id,name', 'resolver:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $session->getKey())
            ->orderBy('asset_code_snapshot')
            ->paginate(50)
            ->withQueryString()
            ->through(static fn (FixedAssetStocktakeItem $item): array => [
                'id' => (int) $item->getKey(),
                'assetId' => (int) $item->fixed_asset_id,
                'assetCode' => $item->asset_code_snapshot,
                'assetName' => $item->asset_name_snapshot,
                'recordedStatus' => $item->recorded_status_snapshot,
                'result' => $item->result,
                'observedCondition' => $item->observed_condition,
                'observedLocation' => $item->observed_location,
                'observedCustodianName' => $item->observedCustodian?->name,
                'observedCustodianUserId' => $item->observed_custodian_user_id === null ? null : (int) $item->observed_custodian_user_id,
                'notes' => $item->notes,
                'revision' => (int) $item->revision,
                'countedAt' => $item->counted_at?->toIso8601String(),
                'counter' => $item->counter?->name,
                'resolutionStatus' => $item->resolution_status,
                'resolutionAction' => $item->resolution_action,
                'resolutionReference' => $item->resolution_reference,
                'resolutionNote' => $item->resolution_note,
                'resolutionRevision' => (int) $item->resolution_revision,
                'resolvedAt' => $item->resolved_at?->toIso8601String(),
                'resolver' => $item->resolver?->name,
            ]);

        $events = FixedAssetStocktakeEvent::query()
            ->with('actor:id,name')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $session->getKey())
            ->orderByDesc('revision')
            ->limit(40)
            ->get()
            ->map(static fn (FixedAssetStocktakeEvent $event): array => [
                'id' => (int) $event->getKey(),
                'revision' => (int) $event->revision,
                'type' => $event->event_type,
                'payload' => $event->payload ?? [],
                'createdAt' => $event->created_at?->toIso8601String(),
                'actor' => $event->actor?->name ?? 'سامانه',
            ])->values();

        return Inertia::render('workspaces/fixed-assets/stocktakes/show', [
            'workspace' => ['id' => (int) $workspace->getKey(), 'name' => (string) $workspace->name],
            'stocktake' => [
                'id' => (int) $session->getKey(),
                'title' => $session->title,
                'branchId' => (int) $session->branch_id,
                'branchName' => $session->branch?->name,
                'status' => $session->status,
                'assetCount' => (int) $session->asset_count,
                'countedCount' => (int) $session->counted_count,
                'foundCount' => (int) $session->found_count,
                'missingCount' => (int) $session->missing_count,
                'openDiscrepancyCount' => (int) $openDiscrepancyCount,
                'revision' => (int) $session->revision,
                'startedAt' => $session->started_at?->toIso8601String(),
                'completedAt' => $session->completed_at?->toIso8601String(),
                'createdBy' => $session->creator?->name,
                'notes' => $session->notes,
            ],
            'items' => $items,
            'custodians' => $custodians,
            'events' => $events->all(),
            'canManage' => $canManage,
        ]);
    }



    public function storeStocktake(
        Request $request,
        Workspace $workspace,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $stocktake = $assets->createStocktake($workspace, $request->user(), $validated);

        return redirect()->route('workspaces.fixed-assets.stocktakes.show', [
            'workspace' => $workspace->getKey(),
            'stocktake' => $stocktake->getKey(),
        ])->with('status', 'fixed-asset-stocktake-created');
    }



    public function countStocktakeItem(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        FixedAssetStocktakeItem $item,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'result' => ['required', 'in:found,missing'],
            'observed_condition' => ['required_if:result,found', 'nullable', 'in:good,fair,damaged,maintenance'],
            'observed_location' => ['nullable', 'string', 'max:160'],
            'observed_custodian_user_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $assets->recordStocktakeItem($workspace, $stocktake, $item, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-stocktake-item-counted');
    }



    public function resolveStocktakeItem(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        FixedAssetStocktakeItem $item,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'resolution_action' => ['required', 'in:asset_located,transfer_reference_recorded,maintenance_reference_recorded,disposal_documentation_recorded,no_change_required'],
            'resolution_reference' => ['required_if:resolution_action,transfer_reference_recorded,maintenance_reference_recorded,disposal_documentation_recorded', 'nullable', 'string', 'max:150'],
            'resolution_note' => ['required', 'string', 'min:2', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $assets->resolveStocktakeItem($workspace, $stocktake, $item, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-stocktake-discrepancy-resolved');
    }



    public function completeStocktake(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $assets->completeStocktake($workspace, $stocktake, $request->user());

        return back()->with('status', 'fixed-asset-stocktake-completed');
    }



    public function cancelStocktake(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $assets->cancelStocktake($workspace, $stocktake, $request->user(), $validated['reason']);

        return back()->with('status', 'fixed-asset-stocktake-cancelled');
    }



    public function exportStocktake(
        Request $request,
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): StreamedResponse {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());
        $session = FixedAssetStocktake::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($stocktake->getKey())
            ->firstOrFail();
        $authorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $request->user(),
            (int) $session->branch_id,
        );

        return response()->streamDownload(function () use ($tenant, $workspace, $session): void {
            // Stream callbacks may run after the request-scoped tenant context
            // has been cleared. Re-establish the already-authorized tenant for
            // the cursor and relationship queries, then restore prior context.
            $tenantContext = app(CurrentTenant::class);
            $previousTenant = $tenantContext->get();
            $tenantContext->set($tenant);
            $stream = false;

            try {
                $stream = fopen('php://output', 'wb');
                if ($stream === false) {
                    return;
                }

                $safe = static function (mixed $value): string|int {
                    $text = (string) ($value ?? '');
                    if (preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1) {
                        $text = "'".$text;
                    }

                    return $text;
                };

                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [
                    'عنوان جلسه',
                    'کد دارایی',
                    'نام دارایی در snapshot',
                    'وضعیت ثبت‌شده در ابتدای جلسه',
                    'نتیجه شمارش',
                    'وضعیت مشاهده‌شده',
                    'محل مشاهده‌شده',
                    'مسئول مشاهده‌شده',
                    'یادداشت',
                    'شمارش توسط',
                    'زمان شمارش',
                    'وضعیت تعیین تکلیف',
                    'اقدام تعیین تکلیف',
                    'مرجع تعیین تکلیف',
                    'شرح تعیین تکلیف',
                    'تعیین تکلیف توسط',
                    'زمان تعیین تکلیف',
                ]);

                foreach (FixedAssetStocktakeItem::query()
                    ->with(['counter:id,name', 'observedCustodian:id,name', 'resolver:id,name'])
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('stocktake_id', $session->getKey())
                    ->orderBy('asset_code_snapshot')
                    ->cursor() as $item) {
                    fputcsv($stream, [
                        $safe($session->title),
                        $safe($item->asset_code_snapshot),
                        $safe($item->asset_name_snapshot),
                        $safe(match ($item->recorded_status_snapshot) {
                            'active' => 'فعال',
                            'idle' => 'راکد',
                            'maintenance' => 'در تعمیر',
                            'disposed' => 'اسقاط‌شده',
                            default => $item->recorded_status_snapshot,
                        }),
                        $safe(match ($item->result) {
                            'found' => 'پیدا شد',
                            'missing' => 'پیدا نشد',
                            default => 'در انتظار شمارش',
                        }),
                        $safe(match ($item->observed_condition) {
                            'good' => 'سالم',
                            'fair' => 'کارکرده',
                            'damaged' => 'آسیب‌دیده',
                            'maintenance' => 'نیازمند تعمیر',
                            default => '',
                        }),
                        $safe($item->observed_location),
                        $safe($item->observedCustodian?->name),
                        $safe($item->notes),
                        $safe($item->counter?->name),
                        $safe($item->counted_at?->toIso8601String()),
                        $safe(match ($item->resolution_status) {
                            'open' => 'باز',
                            'resolved' => 'تعیین تکلیف‌شده',
                            default => 'نیاز به بررسی ندارد',
                        }),
                        $safe(match ($item->resolution_action) {
                            'asset_located' => 'دارایی پیدا شد',
                            'transfer_reference_recorded' => 'مرجع انتقال ثبت شد',
                            'maintenance_reference_recorded' => 'مرجع تعمیر ثبت شد',
                            'disposal_documentation_recorded' => 'مدرک اسقاط ثبت شد',
                            'no_change_required' => 'عدم نیاز به تغییر',
                            default => '',
                        }),
                        $safe($item->resolution_reference),
                        $safe($item->resolution_note),
                        $safe($item->resolver?->name),
                        $safe($item->resolved_at?->toIso8601String()),
                    ]);
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }

                $tenantContext->set($previousTenant);
            }
        }, 'fixed-asset-stocktake-'.$session->getKey().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }



    public function verify(
        Request $request,
        Workspace $workspace,
        FixedAsset $asset,
        WorkspaceFixedAssetService $assets,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'verification_status' => ['required', 'in:found,missing'],
            'observed_condition' => ['required_if:verification_status,found', 'nullable', 'in:good,fair,damaged,maintenance'],
            'observed_location' => ['nullable', 'string', 'max:160'],
            'observed_custodian_user_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $assets->verify($workspace, $asset, $request->user(), $validated);

        return back()->with('status', 'fixed-asset-physically-verified');
    }


}
