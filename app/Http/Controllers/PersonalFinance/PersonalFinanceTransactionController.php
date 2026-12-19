<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\LedgerLine;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Financial\PersonalFinanceWorkspaceScope;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceTransactionController extends Controller
{
    private function personalWorkspace(CurrentTenant $currentTenant): array
    {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        return [$tenant, $workspace];
    }

    public function index(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        EnsureDefaultFinancialCategories $ensureCategories,
        PersonalFinanceWorkspaceScope $workspaceScope,
    ): Response {
        [$tenant, $workspace] = $this->personalWorkspace($currentTenant);
        $authorization->assertCanManage($workspace, $tenant, $request->user());
        $ensureCategories->execute($workspace);
        $scope = $workspaceScope->resolve($tenant, $request->user());

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', Rule::in(LedgerEntry::TYPES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $fromUtc = ! empty($filters['from'])
            ? CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($filters['to'])
            ? CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $entriesQuery = LedgerEntry::query()
            ->with([
                'workspace:id,name',
                'lines.financialAccount:id,name',
                'lines.category:id,name',
                'reversedBy:id,reversal_of_id',
            ])
            ->whereIn('workspace_id', $scope['workspaceIds']);

        if ($fromUtc !== null) {
            $entriesQuery->where('occurred_at', '>=', $fromUtc);
        }

        if ($toExclusiveUtc !== null) {
            $entriesQuery->where('occurred_at', '<', $toExclusiveUtc);
        }

        if (! empty($filters['type'])) {
            $entriesQuery->where('type', $filters['type']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $entriesQuery->where(function ($query) use ($term): void {
                $query->where('description', 'like', $term)
                    ->orWhereHas('lines.financialAccount', fn ($related) => $related->where('name', 'like', $term))
                    ->orWhereHas('lines.category', fn ($related) => $related->where('name', 'like', $term));
            });
        }

        $entries = $entriesQuery
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (LedgerEntry $entry): array => [
                'id' => $entry->getKey(),
                'type' => $entry->type,
                'amount' => $entry->amount,
                'currency' => $entry->currency,
                'description' => $entry->description,
                'occurredAt' => $entry->occurred_at->toIso8601String(),
                'workspaceName' => $entry->workspace?->name,
                'accounts' => $entry->lines
                    ->map(fn (LedgerLine $line): ?string => $line->financialAccount?->name)
                    ->filter()
                    ->unique()
                    ->values(),
                'category' => $entry->lines
                    ->firstWhere('category_id', '!=', null)?->category?->name,
                'reversalOfId' => $entry->reversal_of_id,
                'reversedById' => $entry->reversedBy?->getKey(),
                'canReverse' => (int) $entry->workspace_id === (int) $workspace->getKey()
                    && $entry->type !== 'reversal'
                    && $entry->reversedBy === null,
            ]);

        return Inertia::render('verticals/personal-finance/transactions/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'timezone' => $timezone,
            ],
            'accounts' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'currency']),
            'categories' => FinancialCategory::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'icon', 'color', 'is_system']),
            'entries' => $entries,
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'type' => $filters['type'] ?? '',
                'search' => $filters['search'] ?? '',
            ],
        ]);
    }

    public function store(
        Request $request,
        CurrentTenant $currentTenant,
        RecordFinancialTransaction $recordTransaction,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $validated = $request->validate([
            'type' => ['required', Rule::in(LedgerEntry::POSTABLE_TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'financial_account_id' => ['nullable', 'integer', 'min:1'],
            'destination_account_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $recordTransaction->execute($workspace, $request->user(), $validated);

        return back()->with('status', 'personal-finance-transaction-recorded');
    }

    public function storeCategory(
        Request $request,
        CurrentTenant $currentTenant,
        CreateFinancialCategory $createCategory,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $validated = $request->validate([
            'type' => ['required', Rule::in(FinancialCategory::TYPES)],
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', Rule::in(['house', 'utensils', 'car-front', 'heart-pulse', 'graduation-cap', 'gamepad-2', 'lightbulb', 'shirt', 'paw-print', 'smartphone', 'plane', 'receipt', 'sparkles', 'shapes', 'briefcase-business', 'laptop', 'chart-no-axes-combined', 'gift', 'building-2', 'shopping-bag', 'award', 'wallet'])],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $createCategory->execute(
            $workspace,
            $request->user(),
            $validated['type'],
            $validated['name'],
            $validated['icon'] ?? 'shapes',
            $validated['color'] ?? '#64748b',
        );

        return back()->with('status', 'personal-finance-category-created');
    }

    public function reverse(
        Request $request,
        CurrentTenant $currentTenant,
        LedgerEntry $entry,
        ReverseFinancialTransaction $reverseTransaction,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reverseTransaction->execute(
            $workspace,
            $entry,
            $request->user(),
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'personal-finance-transaction-reversed');
    }
}
