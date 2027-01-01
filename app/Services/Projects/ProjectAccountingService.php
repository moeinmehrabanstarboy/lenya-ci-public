<?php

namespace App\Services\Projects;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Storage\ServerUploadQuota;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProjectAccountingService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly EntitlementService $entitlements,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $auditEvents,
        private readonly RecordFinancialTransaction $financialTransactions,
        private readonly PostFinancialJournalEntry $journals,
        private readonly ReverseFinancialTransaction $reversals,
        private readonly ChartOfAccounts $chart,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
        private readonly ServerUploadQuota $uploadQuota,
        private readonly TenantStorageQuotaService $tenantStorageQuota,
    ) {}

    private function context(int $workspaceId, User $actor, bool $write = false, bool $finance = false): array
    {
        $tenant = $this->currentTenant->require();
        $query = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($write || $finance) {
            $query->lockForUpdate();
        }

        $workspace = $query->first();
        abort_unless($workspace && $workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->profileAccess->assertSupportsModule($workspace, 'projects');

        $tenantMember = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();
        $membership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace لازم است.');
        }

        // Project reads require projects.view; project mutations require projects.manage.
        $projectPermission = 'projects.'.($write ? 'manage' : 'view');
        if (! $this->permissions->allows($membership->role, $projectPermission, (int) $workspace->getKey())) {
            throw new AuthorizationException($write
                ? 'مجوز مدیریت پروژه‌ها و قراردادها را ندارید.'
                : 'مجوز مشاهده پروژه‌ها و قراردادها را ندارید.');
        }

        if ($finance && ! $this->permissions->allows(
            $membership->role,
            $write ? 'finance.manage' : 'finance.view',
            (int) $workspace->getKey(),
        )) {
            throw new AuthorizationException('برای این عملیات مجوز مدیریت مالی نیز لازم است.');
        }

        if ($write || $finance) {
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['status']);

            if (! $organization || $organization->status !== 'active') {
                throw new AuthorizationException('عملیات جدید در سازمان غیرفعال مجاز نیست.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }

        return [$tenant, $workspace, $membership];
    }

    private function project(int $tenantId, int $workspaceId, int $projectId, bool $lock = false, ?User $actor = null, ?string $role = null, bool $write = false): object
    {
        $query = DB::table('project_accounting_projects')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $projectId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $project = $query->first();
        if (! $project) {
            abort(404);
        }

        if ($actor !== null && $role !== null) {
            $this->assertBranch($tenantId, $workspaceId, (int) $actor->getKey(), $role, $project->branch_id !== null ? (int) $project->branch_id : null, $write);
        }

        return $project;
    }

    private function canManageBranch(int $tenantId, int $workspaceId, int $actorId, string $role, ?int $branchId): bool
    {
        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return true;
        }

        if ($branchId === null) {
            return false;
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'organization_id']);

        if (! $branch) {
            return false;
        }

        return DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->where('memberships.user_id', $actorId)
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->where(function ($query) use ($branchId, $branch): void {
                $query->where(function ($direct) use ($branchId): void {
                    $direct->where('memberships.branch_id', $branchId)
                        ->where('memberships.role', 'branch_manager');
                })->orWhere(function ($organization) use ($branch): void {
                    $organization->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();
    }

    private function assertBranch(int $tenantId, int $workspaceId, int $actorId, string $role, ?int $branchId, bool $write = false): void
    {
        if ($branchId === null) {
            if (! $write || in_array($role, ['owner', 'admin', 'manager'], true)) {
                return;
            }

            throw new AuthorizationException('مدیریت پروژه‌های بدون شعبه فقط برای مدیران فضای کاری مجاز است.');
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'organization_id']);

        if (! $branch) {
            throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده فعال یا متعلق به همین فضای کاری نیست.']);
        }

        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $branchRoles = $write
            ? ['branch_manager']
            : ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'];

        $allowed = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->where('memberships.user_id', $actorId)
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->where(function ($query) use ($branchId, $branch, $branchRoles): void {
                $query->where(function ($branchQuery) use ($branchId, $branchRoles): void {
                    $branchQuery->where('memberships.branch_id', $branchId)
                        ->whereIn('memberships.role', $branchRoles);
                })->orWhere(function ($organizationQuery) use ($branch): void {
                    $organizationQuery->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();

        if (! $allowed) {
            throw new AuthorizationException('به پروژه مربوط به این شعبه دسترسی ندارید.');
        }
    }

    /**
     * Return a bounded list of active project viewers inside the project's branch scope.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function stageAssigneeCandidates(int $tenantId, int $workspaceId, ?int $branchId): array
    {
        $roles = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->distinct()
            ->pluck('role')
            ->filter(fn (mixed $role): bool => is_string($role)
                && $this->permissions->allows($role, 'projects.view', $workspaceId))
            ->values()
            ->all();

        if ($roles === []) {
            return [];
        }

        $query = DB::table('workspace_user as memberships')
            ->join('tenant_user as tenant_members', function ($join): void {
                $join->on('tenant_members.tenant_id', '=', 'memberships.tenant_id')
                    ->on('tenant_members.user_id', '=', 'memberships.user_id');
            })
            ->join('users as assignee', 'assignee.id', '=', 'memberships.user_id')
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->whereIn('memberships.role', $roles)
            ->where('memberships.status', 'active')
            ->where('tenant_members.status', 'active')
            ->whereNull('assignee.disabled_at');

        if ($branchId !== null) {
            $projectBranch = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $branchId)
                ->where('status', 'active')
                ->first(['organization_id']);

            if (! $projectBranch) {
                return [];
            }

            $query->where(function ($scope) use ($tenantId, $workspaceId, $branchId, $projectBranch): void {
                $scope->whereIn('memberships.role', ['owner', 'admin', 'manager'])
                    ->orWhereExists(function ($branchMemberships) use ($tenantId, $workspaceId, $branchId, $projectBranch): void {
                        $branchMemberships->selectRaw('1')
                            ->from('branch_memberships as branch_members')
                            ->join('branches as member_branches', function ($join): void {
                                $join->on('member_branches.id', '=', 'branch_members.branch_id')
                                    ->on('member_branches.tenant_id', '=', 'branch_members.tenant_id')
                                    ->on('member_branches.workspace_id', '=', 'branch_members.workspace_id');
                            })
                            ->whereColumn('branch_members.user_id', 'memberships.user_id')
                            ->where('branch_members.tenant_id', $tenantId)
                            ->where('branch_members.workspace_id', $workspaceId)
                            ->where('branch_members.status', 'active')
                            ->where('member_branches.status', 'active')
                            ->where(function ($branchRoles) use ($branchId, $projectBranch): void {
                                $branchRoles->where(function ($direct) use ($branchId): void {
                                    $direct->where('branch_members.branch_id', $branchId)
                                        ->whereIn('branch_members.role', [
                                            'branch_manager', 'supervisor', 'employee', 'viewer', 'operator',
                                        ]);
                                });

                                if ($projectBranch->organization_id !== null) {
                                    $branchRoles->orWhere(function ($organization) use ($projectBranch): void {
                                        $organization->where('branch_members.role', 'organization_manager')
                                            ->where('member_branches.organization_id', $projectBranch->organization_id);
                                    });
                                }
                            });
                    });
            });
        }

        return $query
            ->orderBy('assignee.name')
            ->limit(100)
            ->get(['assignee.id', 'assignee.name'])
            ->map(static fn (object $member): array => [
                'id' => (int) $member->id,
                'name' => mb_substr((string) $member->name, 0, 120, 'UTF-8'),
            ])
            ->values()
            ->all();
    }

    private function key(mixed $value, string $field = 'idempotency_key'): string
    {
        if (! is_string($value) || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'شناسه یکتای عملیات معتبر نیست.']);
        }

        return trim($value);
    }

    private function strictDate(mixed $value, string $field, bool $nullable = false): ?string
    {
        if ($value === null || $value === '') {
            if ($nullable) {
                return null;
            }

            throw ValidationException::withMessages([$field => 'تاریخ الزامی است.']);
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'تاریخ باید به قالب سال-ماه-روز ارسال شود.']);
        }

        $dateValue = trim($value);
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $dateValue);
        } catch (\Throwable) {
            $date = false;
        }

        if (! $date || $date->format('Y-m-d') !== $dateValue) {
            throw ValidationException::withMessages([$field => 'تاریخ تقویمی معتبر نیست؛ قالب YYYY-MM-DD را وارد کنید.']);
        }

        return $dateValue;
    }

    private function decimal(mixed $value, string $field, bool $allowZero = true): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'مقدار باید رشته عددی یا عدد صحیح باشد.']);
        }

        try {
            $amount = Decimal::add(trim((string) $value), '0');
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'مقدار باید عدد معتبر با حداکثر چهار رقم اعشار باشد.']);
        }

        if ($allowZero ? Decimal::compare($amount, '0') < 0 : Decimal::compare($amount, '0') <= 0) {
            throw ValidationException::withMessages([$field => $allowZero ? 'مقدار نمی‌تواند منفی باشد.' : 'مقدار باید بزرگ‌تر از صفر باشد.']);
        }

        return $amount;
    }

    private function percent(mixed $value, string $field): string
    {
        $value = $this->decimal($value, $field);
        if (Decimal::compare($value, '100.0000') > 0) {
            throw ValidationException::withMessages([$field => 'درصد باید بین صفر تا صد باشد.']);
        }

        return $value;
    }

    /**
     * Decimal percentage calculation without float arithmetic.
     * The product is rounded to four decimal places by Decimal::multiply,
     * then divided by 100 using string digits.
     */
    private function percentOf(string $amount, string $percent): string
    {
        $product = Decimal::multiply($amount, $percent);
        $negative = str_starts_with($product, '-');
        $digits = str_replace(['-', '.'], '', $product);
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return '0.0000';
        }

        $kept = strlen($digits) > 2 ? substr($digits, 0, -2) : '0';
        $discarded = strlen($digits) > 2 ? substr($digits, -2) : str_pad($digits, 2, '0', STR_PAD_LEFT);

        if ((int) $discarded >= 50) {
            $kept = $this->incrementDigits($kept);
        }

        $kept = str_pad($kept, 5, '0', STR_PAD_LEFT);
        $formatted = substr($kept, 0, -4).'.'.substr($kept, -4);

        return $negative && $formatted !== '0.0000' ? '-'.$formatted : $formatted;
    }

    private function incrementDigits(string $digits): string
    {
        $digits = $digits === '' ? '0' : $digits;
        for ($index = strlen($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '9') {
                $digits[$index] = (string) ((int) $digits[$index] + 1);

                return $digits;
            }
            $digits[$index] = '0';
        }

        return '1'.$digits;
    }

    private function audit($tenant, Workspace $workspace, User $actor, string $event, int $subjectId, array $metadata = []): void
    {
        $metadata['role'] ??= DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        $this->auditEvents->execute($tenant, $workspace, $actor, $event, $subjectId, $metadata);
    }

    private function projectEvent($tenant, Workspace $workspace, User $actor, int $projectId, string $event, string $idempotencyKey, array $metadata = []): void
    {
        $eventKey = 'proj-'.substr(hash('sha256', $event.':'.$idempotencyKey), 0, 55);
        $payloadHash = hash('sha256', json_encode([$event, $metadata], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        DB::table('project_accounting_events')->insertOrIgnore([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'actor_user_id' => $actor->getKey(),
            'event_key' => $event,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'idempotency_key' => $eventKey,
            'payload_hash' => $payloadHash,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertProjectParty(
        int $tenantId,
        int $workspaceId,
        object $project,
        string $role,
        int $partyId,
        array $types,
        string $field,
    ): object {
        $party = $this->assertParty($tenantId, $workspaceId, $partyId, $types, $field);

        if (! in_array($role, ['owner', 'admin', 'manager'], true)) {
            $allowedPartyIds = collect([$project->client_party_id, $project->contractor_party_id])
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->merge(DB::table('project_accounting_contracts')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('project_id', $project->id)
                    ->whereNotNull('counterparty_party_id')
                    ->pluck('counterparty_party_id')
                    ->map(static fn ($id): int => (int) $id))
                ->unique()
                ->all();

            if (! in_array($partyId, $allowedPartyIds, true)) {
                throw ValidationException::withMessages([
                    $field => 'کاربر شعبه‌ای فقط می‌تواند از طرف‌حساب‌های متصل به همین پروژه استفاده کند.',
                ]);
            }
        }

        return $party;
    }

    private function assertParty(int $tenantId, int $workspaceId, int $partyId, array $types, string $field): object
    {
        $party = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $partyId)
            ->where('status', 'active')
            ->first();

        if (! $party || ! in_array($party->type, $types, true)) {
            throw ValidationException::withMessages([$field => 'طرف قرارداد فعال و از نوع مناسب انتخاب کنید.']);
        }

        return $party;
    }

    /**
     * Return a permission-filtered index of projects and their documents for global search.
     *
     * @return array{projects: list<array{id: int, code: string, title: string, status: string}>, files: list<array{id: int, project_id: int, original_name: string, mime_type: string, project_title: string}>}
     */
    public function searchIndex(int $workspaceId, User $actor, string $search, int $limit = 5): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $tenantId = (int) $tenant->getKey();
        $workspaceKey = (int) $workspace->getKey();
        $tokens = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $limit = max(1, min(10, $limit));

        if ($tokens === []) {
            return ['projects' => [], 'files' => []];
        }

        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $branchIds = [];

        if (! $canViewAllBranches) {
            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenantId)
                ->where('memberships.workspace_id', $workspaceKey)
                ->where('memberships.user_id', $actor->getKey())
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->get([
                    'memberships.branch_id',
                    'memberships.role',
                    'branches.organization_id',
                ]);

            $directBranchIds = $branchMemberships
                ->filter(static fn (object $item): bool => in_array(
                    $item->role,
                    ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'],
                    true,
                ))
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $organizationIds = $branchMemberships
                ->where('role', 'organization_manager')
                ->pluck('organization_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($directBranchIds !== [] || $organizationIds !== []) {
                $branchIds = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceKey)
                    ->where('status', 'active')
                    ->where(static function ($query) use ($directBranchIds, $organizationIds): void {
                        if ($directBranchIds !== []) {
                            $query->whereIn('id', $directBranchIds);
                        }
                        if ($organizationIds !== []) {
                            $query->orWhereIn('organization_id', $organizationIds);
                        }
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $applyBranchScope = static function ($query) use ($canViewAllBranches, $branchIds): void {
            if (! $canViewAllBranches) {
                $query->where(static function ($scope) use ($branchIds): void {
                    $scope->whereNull('projects.branch_id')
                        ->orWhereIn('projects.branch_id', $branchIds);
                });
            }
        };
        $applyTokenFilter = static function ($query, array $columns) use ($tokens): void {
            foreach ($tokens as $token) {
                $query->where(static function ($term) use ($columns, $token): void {
                    foreach ($columns as $column) {
                        $term->orWhere($column, 'like', '%'.$token.'%');
                    }
                });
            }
        };

        $projects = DB::table('project_accounting_projects as projects')
            ->where('projects.tenant_id', $tenantId)
            ->where('projects.workspace_id', $workspaceKey);
        $applyBranchScope($projects);
        $applyTokenFilter($projects, ['projects.title', 'projects.code']);
        $projectResults = $projects
            ->orderBy('projects.title')
            ->orderByDesc('projects.id')
            ->limit($limit)
            ->get([
                'projects.id',
                'projects.code',
                'projects.title',
                'projects.status',
            ])
            ->map(static fn (object $project): array => [
                'id' => (int) $project->id,
                'code' => mb_substr((string) $project->code, 0, 64, 'UTF-8'),
                'title' => mb_substr((string) $project->title, 0, 180, 'UTF-8'),
                'status' => mb_substr((string) $project->status, 0, 20, 'UTF-8'),
            ])
            ->values()
            ->all();

        $files = DB::table('project_accounting_documents as documents')
            ->join('project_accounting_projects as projects', function ($join): void {
                $join->on('projects.id', '=', 'documents.project_id')
                    ->on('projects.tenant_id', '=', 'documents.tenant_id')
                    ->on('projects.workspace_id', '=', 'documents.workspace_id');
            })
            ->where('documents.tenant_id', $tenantId)
            ->where('documents.workspace_id', $workspaceKey);
        $applyBranchScope($files);
        $applyTokenFilter($files, [
            'documents.original_name',
            'projects.title',
            'projects.code',
        ]);
        $fileResults = $files
            ->orderByDesc('documents.created_at')
            ->orderByDesc('documents.id')
            ->limit($limit)
            ->get([
                'documents.id',
                'documents.project_id',
                'documents.original_name',
                'documents.mime_type',
                'projects.title as project_title',
            ])
            ->map(static fn (object $file): array => [
                'id' => (int) $file->id,
                'project_id' => (int) $file->project_id,
                'original_name' => mb_substr((string) $file->original_name, 0, 255, 'UTF-8'),
                'mime_type' => mb_substr((string) $file->mime_type, 0, 120, 'UTF-8'),
                'project_title' => mb_substr((string) $file->project_title, 0, 180, 'UTF-8'),
            ])
            ->values()
            ->all();

        return [
            'projects' => $projectResults,
            'files' => $fileResults,
        ];
    }

    public function pageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $tenantId = (int) $tenant->getKey();
        $workspaceKey = (int) $workspace->getKey();
        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', $workspaceKey);
        $workspaceCurrency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceKey)
            ->value('currency'));
        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $branchIds = [];
        $manageableBranchIds = [];
        $canManageBranches = $canViewAllBranches;

        if (! $canViewAllBranches) {
            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenantId)
                ->where('memberships.workspace_id', $workspaceKey)
                ->where('memberships.user_id', $actor->getKey())
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->get([
                    'memberships.branch_id',
                    'memberships.role',
                    'branches.organization_id',
                ]);

            $directBranchIds = $branchMemberships
                ->filter(static fn (object $item): bool => in_array($item->role, ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'], true))
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $writeBranchIds = $branchMemberships
                ->where('role', 'branch_manager')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $organizationIds = $branchMemberships
                ->where('role', 'organization_manager')
                ->pluck('organization_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($directBranchIds !== [] || $organizationIds !== []) {
                $branchIds = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceKey)
                    ->where('status', 'active')
                    ->where(static function ($query) use ($directBranchIds, $organizationIds): void {
                        if ($directBranchIds !== []) {
                            $query->whereIn('id', $directBranchIds);
                        }
                        if ($organizationIds !== []) {
                            $query->orWhereIn('organization_id', $organizationIds);
                        }
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            if ($writeBranchIds !== [] || $organizationIds !== []) {
                $manageableBranchIds = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceKey)
                    ->where('status', 'active')
                    ->where(static function ($query) use ($writeBranchIds, $organizationIds): void {
                        if ($writeBranchIds !== []) {
                            $query->whereIn('id', $writeBranchIds);
                        }
                        if ($organizationIds !== []) {
                            $query->orWhereIn('organization_id', $organizationIds);
                        }
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            $canManageBranches = $manageableBranchIds !== [];
        }

        $canManage = $this->permissions->allows($membership->role, 'projects.manage', $workspaceKey)
            && $canManageBranches;
        $canManageFinance = $canManage && $this->permissions->allows($membership->role, 'finance.manage', $workspaceKey);

        $projects = DB::table('project_accounting_projects as projects')
            ->leftJoin('operations_parties as clients', function ($join): void {
                $join->on('clients.id', '=', 'projects.client_party_id')
                    ->on('clients.tenant_id', '=', 'projects.tenant_id')
                    ->on('clients.workspace_id', '=', 'projects.workspace_id');
            })
            ->leftJoin('operations_parties as contractors', function ($join): void {
                $join->on('contractors.id', '=', 'projects.contractor_party_id')
                    ->on('contractors.tenant_id', '=', 'projects.tenant_id')
                    ->on('contractors.workspace_id', '=', 'projects.workspace_id');
            })
            ->where('projects.tenant_id', $tenantId)
            ->where('projects.workspace_id', $workspaceKey)
            ->when(! $canViewAllBranches, function ($query) use ($branchIds): void {
                $query->where(function ($scope) use ($branchIds): void {
                    $scope->whereNull('projects.branch_id')->orWhereIn('projects.branch_id', $branchIds);
                });
            })
            ->orderByDesc('projects.updated_at')
            ->paginate(15, [
                'projects.id', 'projects.code', 'projects.title', 'projects.location',
                'projects.starts_on', 'projects.ends_on',
                DB::raw($canViewFinance ? 'projects.budget_amount' : 'NULL as budget_amount'),
                DB::raw($canViewFinance ? 'projects.currency' : 'NULL as currency'),
                'projects.status', 'clients.name as client_name',
                'contractors.name as contractor_name',
            ]);

        $partiesQuery = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceKey)
            ->where('status', 'active');
        // The partner directory is Workspace-wide and has no Branch owner.
        // Match SharedOperationsService: Branch-scoped users do not receive the full directory.
        if (! $canViewAllBranches) {
            $partiesQuery->whereRaw('1 = 0');
        }
        $parties = $partiesQuery->orderBy('name')->get(['id', 'name', 'type']);

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceKey)
            ->where('status', 'active');
        if (! $canViewAllBranches) {
            $branchQuery->whereIn('id', $manageableBranchIds);
        }
        $branches = $branchQuery->orderBy('name')->get(['id', 'name', 'code']);

        $costCenterQuery = DB::table('cost_centers')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceKey)
            ->where('is_active', true);
        if (! $canViewAllBranches) {
            $costCenterQuery->where(static function ($query) use ($manageableBranchIds): void {
                $query->whereNull('branch_id')->orWhereIn('branch_id', $manageableBranchIds);
            });
        }
        $costCenters = $costCenterQuery->orderBy('code')->get(['id', 'code', 'name', 'branch_id']);

        return [
            'workspace' => ['id' => $workspaceKey, 'name' => $workspace->name, 'currency' => $workspaceCurrency],
            'canManage' => $canManage,
            'canManageFinance' => $canManageFinance,
            'canViewFinance' => $canViewFinance,
            'canViewPartnerDirectory' => $canViewAllBranches,
            'projects' => $projects,
            'parties' => $parties,
            'branches' => $branches,
            'costCenters' => $costCenters,
        ];
    }

    /**
     * Return only explicitly selected projects the actor can read in this workspace.
     * Financial columns are removed at query time unless the actor has finance.view.
     *
     * @param  array<int, int>  $ids
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function exportSelectedProjects(int $workspaceId, User $actor, array $ids): \Illuminate\Support\Collection
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $projectIds = array_values(array_unique(array_map(
            static fn ($id): int => (int) $id,
            $ids,
        )));

        abort_if($projectIds === [] || count($projectIds) > 50, 422);

        $tenantId = (int) $tenant->getKey();
        $workspaceKey = (int) $workspace->getKey();
        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', $workspaceKey);

        $projects = DB::table('project_accounting_projects as projects')
            ->leftJoin('operations_parties as clients', function ($join): void {
                $join->on('clients.id', '=', 'projects.client_party_id')
                    ->on('clients.tenant_id', '=', 'projects.tenant_id')
                    ->on('clients.workspace_id', '=', 'projects.workspace_id');
            })
            ->leftJoin('operations_parties as contractors', function ($join): void {
                $join->on('contractors.id', '=', 'projects.contractor_party_id')
                    ->on('contractors.tenant_id', '=', 'projects.tenant_id')
                    ->on('contractors.workspace_id', '=', 'projects.workspace_id');
            })
            ->where('projects.tenant_id', $tenantId)
            ->where('projects.workspace_id', $workspaceKey)
            ->whereIn('projects.id', $projectIds)
            ->orderBy('projects.code')
            ->get([
                'projects.id',
                'projects.branch_id',
                'projects.code',
                'projects.title',
                'projects.location',
                'projects.starts_on',
                'projects.ends_on',
                DB::raw($canViewFinance ? 'projects.budget_amount' : 'NULL as budget_amount'),
                DB::raw($canViewFinance ? 'projects.currency' : 'NULL as currency'),
                'projects.status',
                'clients.name as client_name',
                'contractors.name as contractor_name',
            ]);

        // Never return a partial export: unknown, cross-workspace and cross-tenant IDs fail closed.
        abort_unless($projects->count() === count($projectIds), 404);

        foreach ($projects as $project) {
            $this->assertBranch(
                $tenantId,
                $workspaceKey,
                (int) $actor->getKey(),
                $membership->role,
                $project->branch_id !== null ? (int) $project->branch_id : null,
            );
        }

        return $projects;
    }

    /**
     * Build a branch-scoped portfolio summary for Project dashboard readers.
     * Financial values deliberately remain on separate finance-authorized tools.
     *
     * @return array<string, mixed>
     */
    public function dashboardSummary(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $tenantId = (int) $tenant->getKey();
        $workspaceKey = (int) $workspace->getKey();
        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $branchIds = [];

        if (! $canViewAllBranches) {
            $memberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenantId)
                ->where('memberships.workspace_id', $workspaceKey)
                ->where('memberships.user_id', $actor->getKey())
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->get([
                    'memberships.branch_id',
                    'memberships.role',
                    'branches.organization_id',
                ]);

            $directBranchIds = $memberships
                ->filter(static fn (object $item): bool => in_array(
                    $item->role,
                    ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'],
                    true,
                ))
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $organizationIds = $memberships
                ->where('role', 'organization_manager')
                ->pluck('organization_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($directBranchIds !== [] || $organizationIds !== []) {
                $branchIds = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceKey)
                    ->where('status', 'active')
                    ->where(static function ($query) use ($directBranchIds, $organizationIds): void {
                        if ($directBranchIds !== []) {
                            $query->whereIn('id', $directBranchIds);
                        }
                        if ($organizationIds !== []) {
                            $query->orWhereIn('organization_id', $organizationIds);
                        }
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $applyBranchScope = static function ($query) use ($canViewAllBranches, $branchIds): void {
            if (! $canViewAllBranches) {
                $query->where(static function ($scope) use ($branchIds): void {
                    $scope->whereNull('projects.branch_id')
                        ->orWhereIn('projects.branch_id', $branchIds);
                });
            }
        };

        $projects = DB::table('project_accounting_projects as projects')
            ->where('projects.tenant_id', $tenantId)
            ->where('projects.workspace_id', $workspaceKey);
        $applyBranchScope($projects);

        $totalProjects = (clone $projects)->count();
        $statusCounts = (clone $projects)
            ->select('projects.status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('projects.status')
            ->orderBy('projects.status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 20, 'UTF-8'),
                'total' => (int) $row->total,
            ])
            ->take(12)
            ->values()
            ->all();

        $today = today()->toDateString();
        $endingSoon = today()->addDays(30)->toDateString();
        $overdueProjects = (clone $projects)
            ->whereNotNull('projects.ends_on')
            ->where('projects.ends_on', '<', $today)
            ->whereNotIn('projects.status', ['completed', 'cancelled'])
            ->count();
        $endingSoonProjects = (clone $projects)
            ->whereBetween('projects.ends_on', [$today, $endingSoon])
            ->whereNotIn('projects.status', ['completed', 'cancelled'])
            ->count();

        $recentProjects = (clone $projects)
            ->orderByDesc('projects.updated_at')
            ->orderByDesc('projects.id')
            ->limit(6)
            ->get([
                'projects.code',
                'projects.title',
                'projects.status',
                'projects.starts_on',
                'projects.ends_on',
            ])
            ->take(5)
            ->map(static fn (object $project): array => [
                'code' => mb_substr((string) $project->code, 0, 64, 'UTF-8'),
                'title' => mb_substr((string) $project->title, 0, 180, 'UTF-8'),
                'status' => mb_substr((string) $project->status, 0, 20, 'UTF-8'),
                'starts_on' => (string) ($project->starts_on ?? ''),
                'ends_on' => (string) ($project->ends_on ?? ''),
            ])
            ->values()
            ->all();

        $contracts = DB::table('project_accounting_contracts as contracts')
            ->join('project_accounting_projects as projects', function ($join): void {
                $join->on('projects.id', '=', 'contracts.project_id')
                    ->on('projects.tenant_id', '=', 'contracts.tenant_id')
                    ->on('projects.workspace_id', '=', 'contracts.workspace_id');
            })
            ->where('contracts.tenant_id', $tenantId)
            ->where('contracts.workspace_id', $workspaceKey);
        $applyBranchScope($contracts);
        $contractStatusCounts = (clone $contracts)
            ->select('contracts.status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('contracts.status')
            ->orderBy('contracts.status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 20, 'UTF-8'),
                'total' => (int) $row->total,
            ])
            ->take(12)
            ->values()
            ->all();
        $totalContracts = (clone $contracts)->count();

        $progressReports = DB::table('project_accounting_progress_reports as reports')
            ->join('project_accounting_projects as projects', function ($join): void {
                $join->on('projects.id', '=', 'reports.project_id')
                    ->on('projects.tenant_id', '=', 'reports.tenant_id')
                    ->on('projects.workspace_id', '=', 'reports.workspace_id');
            })
            ->where('reports.tenant_id', $tenantId)
            ->where('reports.workspace_id', $workspaceKey);
        $applyBranchScope($progressReports);
        $progressStatusCounts = (clone $progressReports)
            ->select('reports.status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('reports.status')
            ->orderBy('reports.status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 20, 'UTF-8'),
                'total' => (int) $row->total,
            ])
            ->take(8)
            ->values()
            ->all();
        $totalProgressReports = (clone $progressReports)->count();

        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', $workspaceKey);
        $financialSummaryByCurrency = [];
        $financialSummaryTruncated = false;

        if ($canViewFinance) {
            $financial = [];

            $budgetProjects = clone $projects;
            $budgetProjects
                ->select(['projects.id', 'projects.currency', 'projects.budget_amount'])
                ->orderBy('projects.id')
                ->chunk(500, static function ($rows) use (&$financial): void {
                    foreach ($rows as $row) {
                        $currency = strtoupper((string) $row->currency);
                        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                            continue;
                        }

                        $financial[$currency] ??= [
                            'currency' => $currency,
                            'project_count' => 0,
                            'budget_total' => '0.0000',
                            'income_total' => '0.0000',
                            'expense_total' => '0.0000',
                            'profit_total' => '0.0000',
                        ];
                        $financial[$currency]['project_count']++;
                        $financial[$currency]['budget_total'] = Decimal::add(
                            $financial[$currency]['budget_total'],
                            (string) ($row->budget_amount ?? '0.0000'),
                        );
                    }
                });

            $allocations = DB::table('project_accounting_ledger_allocations as allocations')
                ->join('project_accounting_projects as projects', function ($join): void {
                    $join->on('projects.id', '=', 'allocations.project_id')
                        ->on('projects.tenant_id', '=', 'allocations.tenant_id')
                        ->on('projects.workspace_id', '=', 'allocations.workspace_id');
                })
                ->leftJoin('project_accounting_ledger_allocations as reversed', function ($join): void {
                    $join->on('reversed.id', '=', 'allocations.reverses_allocation_id')
                        ->on('reversed.tenant_id', '=', 'allocations.tenant_id')
                        ->on('reversed.workspace_id', '=', 'allocations.workspace_id');
                })
                ->join('ledger_entries as entries', function ($join): void {
                    $join->on('entries.id', '=', 'allocations.ledger_entry_id')
                        ->on('entries.tenant_id', '=', 'allocations.tenant_id')
                        ->on('entries.workspace_id', '=', 'allocations.workspace_id');
                })
                ->where('allocations.tenant_id', $tenantId)
                ->where('allocations.workspace_id', $workspaceKey)
                ->select([
                    'allocations.id',
                    'allocations.allocation_type',
                    'allocations.allocated_amount',
                    'projects.currency',
                    'reversed.allocation_type as reversed_type',
                ]);
            $applyBranchScope($allocations);

            $allocations
                ->orderBy('allocations.id')
                ->chunk(500, static function ($rows) use (&$financial): void {
                    foreach ($rows as $row) {
                        $currency = strtoupper((string) $row->currency);
                        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                            continue;
                        }

                        $type = (string) $row->allocation_type;
                        if ($type === 'income') {
                            $field = 'income_total';
                            $amount = (string) $row->allocated_amount;
                        } elseif ($type === 'expense') {
                            $field = 'expense_total';
                            $amount = (string) $row->allocated_amount;
                        } elseif ($type === 'reversal' && $row->reversed_type === 'income') {
                            $field = 'income_total';
                            $amount = Decimal::multiply((string) $row->allocated_amount, '-1.0000');
                        } elseif ($type === 'reversal' && $row->reversed_type === 'expense') {
                            $field = 'expense_total';
                            $amount = Decimal::multiply((string) $row->allocated_amount, '-1.0000');
                        } else {
                            continue;
                        }

                        $financial[$currency] ??= [
                            'currency' => $currency,
                            'project_count' => 0,
                            'budget_total' => '0.0000',
                            'income_total' => '0.0000',
                            'expense_total' => '0.0000',
                            'profit_total' => '0.0000',
                        ];
                        $financial[$currency][$field] = Decimal::add(
                            $financial[$currency][$field],
                            $amount,
                        );
                    }
                });

            foreach ($financial as &$totals) {
                $negativeExpenses = Decimal::multiply($totals['expense_total'], '-1.0000');
                $totals['profit_total'] = Decimal::add($totals['income_total'], $negativeExpenses);
            }
            unset($totals);

            ksort($financial, SORT_STRING);
            $financialSummaryTruncated = count($financial) > 20;
            $financialSummaryByCurrency = array_slice(array_values($financial), 0, 20);
        }

        return [
            'workspace_name' => (string) $workspace->name,
            'currency' => strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceKey)
                ->value('currency')),
            'scope_note' => 'پروژه‌های دارای شعبه فقط در صورت دسترسی به همان شعبه شمرده می‌شوند؛ پروژه‌های بدون شعبه برای اعضای مجاز فضای کاری قابل مشاهده‌اند.',
            'can_view_finance' => $canViewFinance,
            'financial_summary_by_currency' => $financialSummaryByCurrency,
            'financial_summary_truncated' => $financialSummaryTruncated,
            'metrics' => [
                'total_projects' => $totalProjects,
                'overdue_projects' => (int) $overdueProjects,
                'ending_soon_projects' => (int) $endingSoonProjects,
                'total_contracts' => $totalContracts,
                'total_progress_reports' => $totalProgressReports,
            ],
            'status_counts' => $statusCounts,
            'contract_status_counts' => $contractStatusCounts,
            'progress_report_status_counts' => $progressStatusCounts,
            'recent_projects' => $recentProjects,
            'recent_projects_truncated' => $totalProjects > count($recentProjects),
        ];
    }

    public function createProject(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 180) {
                throw ValidationException::withMessages(['title' => 'عنوان پروژه معتبر الزامی است.']);
            }

            $branchId = isset($data['branch_id']) && $data['branch_id'] !== '' ? (int) $data['branch_id'] : null;
            if ($branchId === null && ! in_array($membership->role, ['owner', 'admin', 'manager'], true)) {
                throw ValidationException::withMessages([
                    'branch_id' => 'ایجاد پروژه بدون شعبه فقط برای مدیران فضای کاری مجاز است.',
                ]);
            }
            $this->assertBranch((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), (string) $membership->role, $branchId, true);

            $clientId = isset($data['client_party_id']) && $data['client_party_id'] !== '' ? (int) $data['client_party_id'] : null;
            $contractorId = isset($data['contractor_party_id']) && $data['contractor_party_id'] !== '' ? (int) $data['contractor_party_id'] : null;
            if (! in_array($membership->role, ['owner', 'admin', 'manager'], true)) {
                if ($clientId !== null) {
                    throw ValidationException::withMessages([
                        'client_party_id' => 'انتخاب طرف‌حساب جدید فقط در سطح مدیریت فضای کاری مجاز است.',
                    ]);
                }
                if ($contractorId !== null) {
                    throw ValidationException::withMessages([
                        'contractor_party_id' => 'انتخاب طرف‌حساب جدید فقط در سطح مدیریت فضای کاری مجاز است.',
                    ]);
                }
            }
            if ($clientId !== null) {
                $this->assertParty((int) $tenant->getKey(), (int) $workspace->getKey(), $clientId, ['customer', 'both'], 'client_party_id');
            }
            if ($contractorId !== null) {
                $this->assertParty((int) $tenant->getKey(), (int) $workspace->getKey(), $contractorId, ['supplier', 'both'], 'contractor_party_id');
            }

            $costCenterId = isset($data['cost_center_id']) && $data['cost_center_id'] !== '' ? (int) $data['cost_center_id'] : null;
            if ($costCenterId !== null && ! DB::table('cost_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $costCenterId)
                ->where('is_active', true)
                ->exists()) {
                throw ValidationException::withMessages(['cost_center_id' => 'مرکز هزینه فعال همین فضای کاری انتخاب کنید.']);
            }

            $budget = $this->decimal($data['budget_amount'] ?? '0', 'budget_amount');
            if ($costCenterId !== null) {
                $center = DB::table('cost_centers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $costCenterId)
                    ->first(['branch_id']);
                if ($center && $center->branch_id !== null && (int) $center->branch_id !== (int) $branchId) {
                    throw ValidationException::withMessages(['cost_center_id' => 'مرکز هزینه باید با شعبه پروژه یکسان باشد.']);
                }
            }
            $startsOn = $this->strictDate($data['starts_on'] ?? null, 'starts_on', true);
            $endsOn = $this->strictDate($data['ends_on'] ?? null, 'ends_on', true);
            if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
                throw ValidationException::withMessages(['ends_on' => 'تاریخ پایان پروژه قبل از شروع است.']);
            }
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            $organizationCurrency = strtoupper((string) DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->value('currency'));
            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || $currency !== $organizationCurrency) {
                throw ValidationException::withMessages(['currency' => 'واحد پول معتبر نیست.']);
            }

            $hash = hash('sha256', json_encode([
                'title' => $title, 'branch_id' => $branchId,
                'client_party_id' => $clientId, 'contractor_party_id' => $contractorId,
                'cost_center_id' => $costCenterId, 'location' => trim((string) ($data['location'] ?? '')),
                'starts_on' => $startsOn, 'ends_on' => $endsOn,
                'budget_amount' => $budget, 'currency' => $currency,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_projects')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای پروژه دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'projects.project',
                'PRJ',
                'project_accounting_projects',
                'code',
            );

            $id = (int) DB::table('project_accounting_projects')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'client_party_id' => $clientId,
                'contractor_party_id' => $contractorId,
                'cost_center_id' => $costCenterId,
                'code' => $code,
                'title' => $title,
                'location' => filled($data['location'] ?? null) ? trim((string) $data['location']) : null,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'budget_amount' => $budget,
                'currency' => $currency,
                'status' => 'active',
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->projectEvent($tenant, $workspace, $actor, $id, 'project_created', $key, ['code' => $code]);
            $this->audit($tenant, $workspace, $actor, 'projects.project.created', $id, ['code' => $code, 'branch_scoped' => $branchId !== null]);

            return $id;
        });
    }

    public function createContract(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $number = strtoupper(trim((string) ($data['contract_number'] ?? '')));
            $type = (string) ($data['contract_type'] ?? 'main');
            if ($number === '' || mb_strlen($number) > 80 || ! in_array($type, ['main', 'subcontract'], true)) {
                throw ValidationException::withMessages(['contract_number' => 'شماره قرارداد و نوع آن معتبر نیست.']);
            }

            $partyId = isset($data['counterparty_party_id']) ? (int) $data['counterparty_party_id'] : 0;
            $partyTypes = $type === 'main' ? ['customer', 'both'] : ['supplier', 'both'];
            $this->assertProjectParty(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $project,
                (string) $membership->role,
                $partyId,
                $partyTypes,
                'counterparty_party_id',
            );

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId, 'contract_number' => $number,
                'contract_type' => $type, 'counterparty_party_id' => $partyId,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای قرارداد دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('project_accounting_contracts')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'counterparty_party_id' => $partyId,
                'contract_number' => $number,
                'contract_type' => $type,
                'status' => 'draft',
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->projectEvent($tenant, $workspace, $actor, $projectId, 'contract_created', $key, ['contract_id' => $id]);
            $this->audit($tenant, $workspace, $actor, 'projects.contract.created', $id, ['contract_type' => $type]);

            return $id;
        });
    }

    public function createContractRevision(int $workspaceId, int $contractId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $contractId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $contractId)
                ->lockForUpdate()
                ->first();

            if (! $contract || $contract->status === 'cancelled') {
                throw ValidationException::withMessages(['contract_id' => 'قرارداد برای افزودن نسخه معتبر نیست.']);
            }
            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $contract->project_id, true, $actor, (string) $membership->role, true);
            $hasApprovedRevision = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->whereIn('status', ['approved', 'superseded'])
                ->exists();
            $changeSummary = trim((string) ($data['change_summary'] ?? ''));
            if ($hasApprovedRevision && $changeSummary === '') {
                throw ValidationException::withMessages([
                    'change_summary' => 'برای اصلاح یا الحاقیه قرارداد، شرح تغییرات الزامی است.',
                ]);
            }

            $amount = $this->decimal($data['contract_amount'] ?? null, 'contract_amount', false);
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || $currency !== strtoupper((string) $project->currency)) {
                throw ValidationException::withMessages(['currency' => 'واحد پول قرارداد باید با ارز پایه پروژه یکسان باشد.']);
            }
            $advance = $this->percent($data['advance_percent'] ?? '0', 'advance_percent');
            $retention = $this->percent($data['retention_percent'] ?? '0', 'retention_percent');
            if (Decimal::compare(Decimal::add($advance, $retention), '100') > 0) {
                throw ValidationException::withMessages([
                    'retention_percent' => 'مجموع درصد پیش‌پرداخت و سپرده نمی‌تواند از ۱۰۰ درصد بیشتر باشد.',
                ]);
            }
            $guarantee = $this->decimal($data['guarantee_amount'] ?? '0', 'guarantee_amount');
            $startsOn = $this->strictDate($data['starts_on'] ?? null, 'starts_on', true);
            $endsOn = $this->strictDate($data['ends_on'] ?? null, 'ends_on', true);
            if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
                throw ValidationException::withMessages(['ends_on' => 'تاریخ پایان قرارداد قبل از شروع است.']);
            }

            $milestones = $data['milestones'] ?? [];
            if (! is_array($milestones) || count($milestones) > 100) {
                throw ValidationException::withMessages(['milestones' => 'فهرست پرداخت‌های مرحله‌ای معتبر نیست.']);
            }

            $normalizedMilestones = [];
            $milestoneTotal = '0.0000';
            foreach ($milestones as $index => $milestone) {
                $title = trim((string) ($milestone['title'] ?? ''));
                if ($title === '' || mb_strlen($title) > 180) {
                    throw ValidationException::withMessages(['milestones.'.$index.'.title' => 'عنوان مرحله قرارداد الزامی است.']);
                }
                $milestoneAmount = $this->decimal($milestone['amount'] ?? null, 'milestones.'.$index.'.amount', false);
                $milestoneTotal = Decimal::add($milestoneTotal, $milestoneAmount);
                $normalizedMilestones[] = [
                    'sequence' => $index + 1,
                    'title' => $title,
                    'amount' => $milestoneAmount,
                    'planned_on' => $this->strictDate($milestone['planned_on'] ?? null, 'milestones.'.$index.'.planned_on', true),
                ];
            }

            if (Decimal::compare($milestoneTotal, $amount) > 0) {
                throw ValidationException::withMessages(['milestones' => 'جمع مراحل پرداخت از مبلغ قرارداد بیشتر است.']);
            }

            $hash = hash('sha256', json_encode([
                'contract_id' => $contractId, 'amount' => $amount, 'currency' => $currency,
                'advance' => $advance, 'retention' => $retention, 'guarantee' => $guarantee,
                'starts_on' => $startsOn, 'ends_on' => $endsOn,
                'terms' => trim((string) ($data['terms'] ?? '')),
                'change_summary' => $changeSummary,
                'milestones' => $normalizedMilestones,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای نسخه قراردادی متفاوت استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if (DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('status', 'draft')
                ->exists()) {
                throw ValidationException::withMessages(['contract_revision' => 'برای این قرارداد یک نسخه پیش‌نویس باز وجود دارد؛ ابتدا آن را تأیید یا تعیین‌تکلیف کنید.']);
            }

            $number = (int) DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->lockForUpdate()
                ->max('revision_number') + 1;

            $revisionId = (int) DB::table('project_accounting_contract_revisions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'contract_id' => $contractId,
                'revision_number' => $number,
                'contract_amount' => $amount,
                'currency' => $currency,
                'advance_percent' => $advance,
                'retention_percent' => $retention,
                'guarantee_amount' => $guarantee,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'terms' => filled($data['terms'] ?? null) ? trim((string) $data['terms']) : null,
                'change_summary' => $changeSummary !== '' ? $changeSummary : null,
                'status' => 'draft',
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedMilestones as $milestone) {
                DB::table('project_accounting_contract_milestones')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'contract_revision_id' => $revisionId,
                    ...$milestone,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit($tenant, $workspace, $actor, 'projects.contract.revision.created', $revisionId, [
                'revision_number' => $number,
                'change_summary' => filled($data['change_summary'] ?? null),
            ]);

            return $revisionId;
        });
    }

    public function approveContractRevision(int $workspaceId, int $revisionId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $revisionId, $actor): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $revision = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->lockForUpdate()
                ->first();

            if (! $revision) {
                abort(404);
            }

            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revision->contract_id)
                ->lockForUpdate()
                ->first();

            if (! $contract) {
                abort(404);
            }
            if ($contract->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'contract_id' => 'قرارداد لغوشده قابل فعال‌سازی مجدد از طریق تأیید نسخه نیست.',
                ]);
            }
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $contract->project_id, true, $actor, (string) $membership->role, true);

            if (in_array($revision->status, ['approved', 'superseded'], true)) {
                return;
            }
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages(['revision' => 'فقط نسخه پیش‌نویس قرارداد قابل تأیید است.']);
            }

            $otherOpenDraftExists = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contract->id)
                ->where('status', 'draft')
                ->where('id', '<>', $revisionId)
                ->exists();
            if ($otherOpenDraftExists) {
                throw ValidationException::withMessages([
                    'revision' => 'نسخه پیش‌نویس دیگری برای این قرارداد باز است؛ ابتدا آن را لغو یا تعیین‌تکلیف کنید.',
                ]);
            }

            $previousRevisions = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contract->id)
                ->where('status', 'approved')
                ->where('id', '<>', $revisionId)
                ->orderBy('revision_number')
                ->lockForUpdate()
                ->get(['id', 'revision_number']);

            if ($previousRevisions->isNotEmpty()) {
                $organization = DB::table('organizations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->first(['currency', 'currency_precision', 'rounding_mode']);

                if (! $organization
                    || strtoupper((string) $organization->currency) !== strtoupper((string) $revision->currency)) {
                    throw ValidationException::withMessages([
                        'currency' => 'ارز سازمان و نسخه جدید قرارداد باید یکسان باشد.',
                    ]);
                }

                $previousRevisionIds = DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contract->id)
                    ->whereIn('status', ['approved', 'superseded'])
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
                $alreadyRecovered = DB::table('project_accounting_valuations as valuations')
                    ->where('valuations.tenant_id', $tenant->getKey())
                    ->where('valuations.workspace_id', $workspace->getKey())
                    ->where('valuations.contract_id', $contract->id)
                    ->whereIn('valuations.contract_revision_id', $previousRevisionIds)
                    ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                    ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                        $query->selectRaw('1')
                            ->from('project_accounting_valuations as corrections')
                            ->where('corrections.tenant_id', $tenant->getKey())
                            ->where('corrections.workspace_id', $workspace->getKey())
                            ->whereColumn('corrections.correction_of_id', 'valuations.id')
                            ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                    })
                    ->sum('valuations.advance_recovery');

                $precision = (int) ($organization->currency_precision ?? 2);
                $rounding = (string) ($organization->rounding_mode ?? 'half_up');
                $alreadyRecovered = $this->currencyPolicy->normalize(
                    $alreadyRecovered,
                    $precision,
                    $rounding,
                );
                $revisedAdvanceCap = $this->currencyPolicy->normalize(
                    $this->percentOf(
                        (string) $revision->contract_amount,
                        (string) $revision->advance_percent,
                    ),
                    $precision,
                    $rounding,
                );

                if (Decimal::compare($alreadyRecovered, $revisedAdvanceCap) > 0) {
                    throw ValidationException::withMessages([
                        'advance_percent' => 'سقف پیش‌پرداخت نسخه جدید از مبالغ قبلاً مستهلک‌شده کمتر است؛ برای جلوگیری از مغایرت مالی، نسخه را با این شرایط تأیید نکنید.',
                    ]);
                }

                $alreadyValued = DB::table('project_accounting_valuations as valuations')
                    ->where('valuations.tenant_id', $tenant->getKey())
                    ->where('valuations.workspace_id', $workspace->getKey())
                    ->where('valuations.contract_id', $contract->id)
                    ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                    ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                        $query->selectRaw('1')
                            ->from('project_accounting_valuations as corrections')
                            ->where('corrections.tenant_id', $tenant->getKey())
                            ->where('corrections.workspace_id', $workspace->getKey())
                            ->whereColumn('corrections.correction_of_id', 'valuations.id')
                            ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                    })
                    ->sum('valuations.gross_amount');
                $alreadyValued = $this->currencyPolicy->normalize(
                    $alreadyValued,
                    $precision,
                    $rounding,
                );
                $revisedContractAmount = $this->currencyPolicy->normalize(
                    (string) $revision->contract_amount,
                    $precision,
                    $rounding,
                );

                if (Decimal::compare($alreadyValued, $revisedContractAmount) > 0) {
                    throw ValidationException::withMessages([
                        'contract_amount' => 'مبلغ کامل نسخه جدید از صورت‌وضعیت‌های ثبت‌شده و اصلاحات فعال کمتر است؛ نسخه را با این مبلغ تأیید نکنید.',
                    ]);
                }

                $alreadyRetained = DB::table('project_accounting_valuations as valuations')
                    ->where('valuations.tenant_id', $tenant->getKey())
                    ->where('valuations.workspace_id', $workspace->getKey())
                    ->where('valuations.contract_id', $contract->id)
                    ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                    ->whereNull('valuations.retention_released_at')
                    ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                        $query->selectRaw('1')
                            ->from('project_accounting_valuations as corrections')
                            ->where('corrections.tenant_id', $tenant->getKey())
                            ->where('corrections.workspace_id', $workspace->getKey())
                            ->whereColumn('corrections.correction_of_id', 'valuations.id')
                            ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                    })
                    ->sum('valuations.retention_amount');
                $alreadyRetained = $this->currencyPolicy->normalize(
                    $alreadyRetained,
                    $precision,
                    $rounding,
                );
                $revisedRetentionCap = $this->currencyPolicy->normalize(
                    $this->percentOf(
                        (string) $revision->contract_amount,
                        (string) $revision->retention_percent,
                    ),
                    $precision,
                    $rounding,
                );

                if (Decimal::compare($alreadyRetained, $revisedRetentionCap) > 0) {
                    throw ValidationException::withMessages([
                        'retention_percent' => 'سقف سپرده نسخه جدید از سپرده‌های نگهداری‌شده و آزاد‌نشده کمتر است؛ ابتدا وضعیت سپرده‌های قبلی را تعیین‌تکلیف کنید.',
                    ]);
                }

                // Active, unexpired guarantees remain contract commitments even
                // when they were issued against a revision that is now superseded.
                // Issue operations lock the same contract row, so this check is
                // serialized with new guarantees and cannot approve a smaller cap
                // while another guarantee is being issued.
                $alreadyGuaranteed = DB::table('project_accounting_contract_guarantees')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contract->id)
                    ->where('status', 'active')
                    ->whereDate('expires_on', '>=', today()->toDateString())
                    ->lockForUpdate()
                    ->get(['amount'])
                    ->reduce(
                        static fn (string $total, object $guarantee): string => Decimal::add($total, (string) $guarantee->amount),
                        '0.0000',
                    );
                $alreadyGuaranteed = $this->currencyPolicy->normalize(
                    $alreadyGuaranteed,
                    $precision,
                    $rounding,
                );
                $revisedGuaranteeCap = $this->currencyPolicy->normalize(
                    (string) $revision->guarantee_amount,
                    $precision,
                    $rounding,
                );

                if (Decimal::compare($alreadyGuaranteed, $revisedGuaranteeCap) > 0) {
                    throw ValidationException::withMessages([
                        'guarantee_amount' => 'سقف ضمانت نسخه جدید از ضمانت‌نامه‌های فعال و منقضی‌نشده کمتر است؛ ابتدا تعهدهای قبلی را آزاد یا تعیین‌تکلیف کنید.',
                    ]);
                }
            }

            foreach ($previousRevisions as $previousRevision) {
                DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $previousRevision->id)
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
                $this->audit($tenant, $workspace, $actor, 'projects.contract.revision.superseded', (int) $previousRevision->id, [
                    'superseded_by_revision_id' => $revisionId,
                    'revision_number' => (int) $previousRevision->revision_number,
                ]);
            }

            DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->update([
                    'status' => 'approved',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $contract->id)
                ->update(['status' => 'active', 'updated_at' => now()]);

            $this->audit($tenant, $workspace, $actor, 'projects.contract.revision.approved', $revisionId, [
                'revision_number' => (int) $revision->revision_number,
                'change_summary' => $revision->change_summary,
                'superseded_revision_ids' => $previousRevisions->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            ]);
        });
    }

    public function cancelContractRevision(int $workspaceId, int $revisionId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $revisionId, $actor): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $revision = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->lockForUpdate()
                ->first();

            if (! $revision) {
                abort(404);
            }

            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revision->contract_id)
                ->lockForUpdate()
                ->first();

            if (! $contract) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $contract->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            if ($revision->status === 'cancelled') {
                return;
            }
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages([
                    'revision' => 'فقط پیش‌نویس باز قرارداد قابل لغو است؛ نسخه مصوب یا تاریخی تغییر نمی‌کند.',
                ]);
            }

            DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'projects.contract.revision.cancelled', $revisionId, [
                'contract_id' => (int) $contract->id,
                'revision_number' => (int) $revision->revision_number,
                'change_summary' => $revision->change_summary,
            ]);
        });
    }

    public function issueContractGuarantee(int $workspaceId, int $contractId, User $actor, array $data): int
    {
        $key = $this->key($data['idempotency_key'] ?? null);
        $tenantId = $this->currentTenant->require()->getKey();
        $existingGuarantee = DB::table('project_accounting_contract_guarantees')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $key)
            ->exists();

        // New guarantee requests verify the exact private document snapshot before
        // opening the write transaction so integrity-failure Audit events persist.
        // An existing idempotency key is resolved inside the transaction by payload
        // hash and returns the original record even if its document later changes.
        $verifiedDocumentProjectId = null;
        if (! $existingGuarantee && isset($data['document_id']) && $data['document_id'] !== '') {
            $verifiedDocument = $this->resolvePrivateDocument(
                $workspaceId,
                (int) $data['document_id'],
                $actor,
                false,
            );
            $verifiedDocumentProjectId = (int) $verifiedDocument['project_id'];
        }

        return DB::transaction(function () use ($workspaceId, $contractId, $actor, $data, $key, $verifiedDocumentProjectId): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $contractId)
                ->lockForUpdate()
                ->first();

            if (! $contract || $contract->status !== 'active') {
                throw ValidationException::withMessages([
                    'contract_id' => 'ضمانت فقط برای قرارداد فعال ثبت می‌شود.',
                ]);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $contract->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            $revisionId = (int) ($data['contract_revision_id'] ?? 0);
            $revision = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('id', $revisionId)
                ->whereIn('status', ['approved', 'superseded'])
                ->lockForUpdate()
                ->first();

            if (! $revision) {
                throw ValidationException::withMessages(['contract_revision_id' => 'نسخه مصوب همین قرارداد را انتخاب کنید.']);
            }

            $guaranteeType = (string) ($data['guarantee_type'] ?? '');
            $instrumentType = (string) ($data['instrument_type'] ?? '');
            if (! in_array($guaranteeType, ['advance', 'performance', 'retention', 'other'], true)) {
                throw ValidationException::withMessages(['guarantee_type' => 'نوع ضمانت معتبر نیست.']);
            }
            if (! in_array($instrumentType, ['bank_guarantee', 'cash', 'check', 'promissory_note', 'other'], true)) {
                throw ValidationException::withMessages(['instrument_type' => 'نوع سند تضمین معتبر نیست.']);
            }

            $referenceNumber = trim((string) ($data['reference_number'] ?? ''));
            $issuerName = trim((string) ($data['issuer_name'] ?? ''));
            $issuedOn = (string) ($data['issued_on'] ?? '');
            $expiresOn = (string) ($data['expires_on'] ?? '');
            $amountInput = $this->decimal($data['amount'] ?? null, 'amount', false);
            $notes = trim((string) ($data['notes'] ?? ''));
            $documentId = isset($data['document_id']) && $data['document_id'] !== ''
                ? (int) $data['document_id']
                : null;
            $milestoneId = isset($data['contract_milestone_id']) && $data['contract_milestone_id'] !== ''
                ? (int) $data['contract_milestone_id']
                : null;

            if ($referenceNumber === '' || mb_strlen($referenceNumber) > 100
                || $issuerName === '' || mb_strlen($issuerName) > 180) {
                throw ValidationException::withMessages(['reference_number' => 'شماره ضمانت و نام صادرکننده الزامی است.']);
            }
            try {
                $issuedDate = Carbon::createFromFormat('!Y-m-d', $issuedOn);
                $expiresDate = Carbon::createFromFormat('!Y-m-d', $expiresOn);
            } catch (\Throwable) {
                $issuedDate = false;
                $expiresDate = false;
            }

            if (! $issuedDate
                || ! $expiresDate
                || $issuedDate->format('Y-m-d') !== $issuedOn
                || $expiresDate->format('Y-m-d') !== $expiresOn
                || $expiresDate->lessThan($issuedDate)) {
                throw ValidationException::withMessages(['expires_on' => 'تاریخ صدور و انقضای ضمانت باید معتبر و انقضا برابر یا بعد از صدور باشد.']);
            }
            if ($notes !== '' && mb_strlen($notes) > 5000) {
                throw ValidationException::withMessages(['notes' => 'یادداشت ضمانت نباید بیش از ۵۰۰۰ نویسه باشد.']);
            }

            $hash = hash('sha256', json_encode([
                'contract_id' => $contractId,
                'revision_id' => $revisionId,
                'document_id' => $documentId,
                'contract_milestone_id' => $milestoneId,
                'guarantee_type' => $guaranteeType,
                'instrument_type' => $instrumentType,
                'reference_number' => $referenceNumber,
                'issuer_name' => $issuerName,
                // Keep the original request precision in the idempotency hash so
                // retries of guarantees created before currency normalization remain valid.
                'amount' => $amountInput,
                'issued_on' => $issuedOn,
                'expires_on' => $expiresOn,
                'notes' => $notes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_contract_guarantees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای ضمانت دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($contract->status !== 'active') {
                throw ValidationException::withMessages(['contract_id' => 'ضمانت فقط برای قرارداد فعال ثبت می‌شود.']);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);
            if (! $organization
                || strtoupper((string) $organization->currency) !== strtoupper((string) $revision->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'ارز ضمانت باید با ارز مبنای سازمان و نسخه قرارداد یکسان باشد.',
                ]);
            }
            $currencyPrecision = (int) ($organization->currency_precision ?? 2);
            $roundingMode = (string) ($organization->rounding_mode ?? 'half_up');
            $amount = $this->currencyPolicy->normalize($amountInput, $currencyPrecision, $roundingMode);
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ ضمانت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            if ($milestoneId !== null && ! DB::table('project_accounting_contract_milestones')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_revision_id', $revisionId)
                ->where('id', $milestoneId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'contract_milestone_id' => 'مرحله انتخاب‌شده باید متعلق به همان نسخه قرارداد باشد.',
                ]);
            }

            if ($documentId !== null
                && ($verifiedDocumentProjectId === null
                    || $verifiedDocumentProjectId !== (int) $contract->project_id)) {
                throw ValidationException::withMessages([
                    'document_id' => 'مدرک باید متعلق به همین پروژه قرارداد باشد.',
                ]);
            }

            $latestApprovedRevisionId = (int) DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('status', 'approved')
                ->orderByDesc('revision_number')
                ->value('id');

            if ($revision->status !== 'approved' || $latestApprovedRevisionId !== $revisionId) {
                throw ValidationException::withMessages([
                    'contract_revision_id' => 'ضمانت جدید باید بر اساس آخرین نسخه مصوب قرارداد صادر شود.',
                ]);
            }

            $duplicateReference = DB::table('project_accounting_contract_guarantees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('issuer_name', $issuerName)
                ->where('reference_number', $referenceNumber)
                ->exists();

            if ($duplicateReference) {
                throw ValidationException::withMessages([
                    'reference_number' => 'این شماره ضمانت از همین صادرکننده قبلاً در فضای کاری ثبت شده است.',
                ]);
            }

            $guaranteeCap = $this->currencyPolicy->normalize(
                (string) $revision->guarantee_amount,
                $currencyPrecision,
                $roundingMode,
            );
            if (Decimal::compare($guaranteeCap, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'برای این نسخه قرارداد سقف ضمانت مصوب تعریف نشده است.']);
            }

            $outstanding = DB::table('project_accounting_contract_guarantees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('status', 'active')
                ->whereDate('expires_on', '>=', today()->toDateString())
                ->lockForUpdate()
                ->get(['amount'])
                ->reduce(
                    static fn (string $total, object $guarantee): string => Decimal::add($total, (string) $guarantee->amount),
                    '0.0000',
                );
            $outstanding = $this->currencyPolicy->normalize($outstanding, $currencyPrecision, $roundingMode);

            $available = Decimal::compare($outstanding, $guaranteeCap) >= 0
                ? '0.0000'
                : Decimal::subtract($guaranteeCap, $outstanding);
            if (Decimal::compare($amount, $available) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ ضمانت از سقف تضمین باقی‌مانده در نسخه مصوب قرارداد بیشتر است.',
                ]);
            }

            $id = (int) DB::table('project_accounting_contract_guarantees')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'contract_id' => $contractId,
                'contract_revision_id' => $revisionId,
                'document_id' => $documentId,
                'contract_milestone_id' => $milestoneId,
                'guarantee_type' => $guaranteeType,
                'instrument_type' => $instrumentType,
                'reference_number' => $referenceNumber,
                'issuer_name' => $issuerName,
                'amount' => $amount,
                'currency' => strtoupper((string) $revision->currency),
                'issued_on' => $issuedOn,
                'expires_on' => $expiresOn,
                'status' => 'active',
                'notes' => $notes !== '' ? $notes : null,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->projectEvent($tenant, $workspace, $actor, (int) $contract->project_id, 'contract_guarantee_issued', $key, [
                'guarantee_id' => $id,
                'contract_id' => $contractId,
                'contract_revision_id' => $revisionId,
                'contract_milestone_id' => $milestoneId,
                'guarantee_type' => $guaranteeType,
                'amount' => $amount,
                'currency' => strtoupper((string) $revision->currency),
                'expires_on' => $expiresOn,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.contract.guarantee.issued', $id, [
                'contract_id' => $contractId,
                'contract_revision_id' => $revisionId,
                'contract_milestone_id' => $milestoneId,
                'guarantee_type' => $guaranteeType,
                'amount' => $amount,
                'currency' => strtoupper((string) $revision->currency),
                'expires_on' => $expiresOn,
            ]);

            return $id;
        });
    }

    public function releaseContractGuarantee(int $workspaceId, int $guaranteeId, User $actor, ?string $releaseNote = null): void
    {
        DB::transaction(function () use ($workspaceId, $guaranteeId, $actor, $releaseNote): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $guarantee = DB::table('project_accounting_contract_guarantees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $guaranteeId)
                ->lockForUpdate()
                ->first();

            if (! $guarantee) {
                abort(404);
            }

            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $guarantee->contract_id)
                ->first();

            if (! $contract) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $contract->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            if ($guarantee->status === 'released') {
                return;
            }
            if ($guarantee->status !== 'active') {
                throw ValidationException::withMessages(['guarantee' => 'وضعیت این ضمانت قابل آزادسازی نیست.']);
            }

            $note = trim((string) $releaseNote);
            if (mb_strlen($note) > 500) {
                throw ValidationException::withMessages([
                    'release_note' => 'دلیل آزادسازی ضمانت نباید بیش از ۵۰۰ نویسه باشد.',
                ]);
            }

            DB::table('project_accounting_contract_guarantees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $guaranteeId)
                ->update([
                    'status' => 'released',
                    'released_at' => now(),
                    'released_by' => $actor->getKey(),
                    'release_note' => $note !== '' ? $note : null,
                    'updated_at' => now(),
                ]);

            $this->projectEvent($tenant, $workspace, $actor, (int) $contract->project_id, 'contract_guarantee_released', 'guarantee-release-'.$guaranteeId, [
                'guarantee_id' => $guaranteeId,
                'contract_id' => (int) $contract->id,
                'amount' => (string) $guarantee->amount,
                'currency' => (string) $guarantee->currency,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.contract.guarantee.released', $guaranteeId, [
                'contract_id' => (int) $contract->id,
                'amount' => (string) $guarantee->amount,
                'currency' => (string) $guarantee->currency,
            ]);
        });
    }

    public function createWbsRevision(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '' || mb_strlen($reason) > 2000) {
                throw ValidationException::withMessages(['reason' => 'دلیل تغییر ساختار الزامی و حداکثر ۲۰۰۰ نویسه است.']);
            }

            $baseRevision = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('status', 'approved')
                ->orderByDesc('revision_number')
                ->lockForUpdate()
                ->first();

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای نسخه دیگری از ساختار شکست استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $draftExists = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('status', 'draft')
                ->exists();

            if ($draftExists) {
                throw ValidationException::withMessages(['reason' => 'یک نسخه پیش‌نویس باز وجود دارد؛ ابتدا آن را تکمیل یا تعیین‌تکلیف کنید.']);
            }

            $revisionNumber = (int) DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->max('revision_number') + 1;

            $revisionId = (int) DB::table('project_accounting_wbs_revisions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'based_on_revision_id' => $baseRevision?->id,
                'revision_number' => $revisionNumber,
                'status' => 'draft',
                'change_reason' => $reason,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'approved_by' => null,
                'approved_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $clonedStages = 0;
            if ($baseRevision) {
                $sourceStages = DB::table('project_accounting_stages')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('wbs_revision_id', $baseRevision->id)
                    ->orderBy('id')
                    ->get();

                $stageMap = [];
                foreach ($sourceStages as $source) {
                    $cloneKey = 'wbs-clone-'.substr(hash('sha256', $key.':'.$source->id), 0, 40);
                    $cloneHash = hash('sha256', json_encode([
                        'revision_id' => $revisionId,
                        'source_stage_id' => (int) $source->id,
                        'code' => $source->code,
                        'title' => $source->title,
                        'weight_percent' => (string) $source->weight_percent,
                        'budget_amount' => (string) $source->budget_amount,
                        'planned_start_on' => $source->planned_start_on,
                        'planned_finish_on' => $source->planned_finish_on,
                        'sort_order' => (int) $source->sort_order,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                    $cloneId = (int) DB::table('project_accounting_stages')->insertGetId([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'project_id' => $projectId,
                        'wbs_revision_id' => $revisionId,
                        'parent_stage_id' => null,
                        'code' => $source->code,
                        'title' => $source->title,
                        'weight_percent' => $source->weight_percent,
                        'budget_amount' => $source->budget_amount,
                        'planned_start_on' => $source->planned_start_on,
                        'planned_finish_on' => $source->planned_finish_on,
                        'sort_order' => $source->sort_order,
                        'status' => 'draft',
                        'approved_by' => null,
                        'approved_at' => null,
                        'idempotency_key' => $cloneKey,
                        'payload_hash' => $cloneHash,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $stageMap[(int) $source->id] = $cloneId;

                    $sourceAssignment = DB::table('project_accounting_stage_assignments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('project_id', $projectId)
                        ->where('stage_id', $source->id)
                        ->first(['assignee_user_id', 'assigned_by', 'assigned_at']);

                    if ($sourceAssignment) {
                        DB::table('project_accounting_stage_assignments')->insert([
                            'tenant_id' => $tenant->getKey(),
                            'workspace_id' => $workspace->getKey(),
                            'project_id' => $projectId,
                            'stage_id' => $cloneId,
                            'assignee_user_id' => $sourceAssignment->assignee_user_id,
                            'assigned_by' => $sourceAssignment->assigned_by,
                            'assigned_at' => $sourceAssignment->assigned_at,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $clonedStages++;
                }

                foreach ($sourceStages as $source) {
                    if ($source->parent_stage_id === null) {
                        continue;
                    }

                    $cloneId = $stageMap[(int) $source->id] ?? null;
                    $parentCloneId = $stageMap[(int) $source->parent_stage_id] ?? null;
                    if ($cloneId !== null && $parentCloneId !== null) {
                        DB::table('project_accounting_stages')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('id', $cloneId)
                            ->update(['parent_stage_id' => $parentCloneId, 'updated_at' => now()]);
                    }
                }
            }

            $this->audit($tenant, $workspace, $actor, 'projects.wbs.revision.created', $revisionId, [
                'revision_number' => $revisionNumber,
                'based_on_revision_id' => $baseRevision?->id,
                'cloned_stage_count' => $clonedStages,
                'has_reason' => $reason !== '',
            ]);

            return $revisionId;
        });
    }

    public function cancelWbsRevision(int $workspaceId, int $revisionId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $revisionId, $actor): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $revision = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->lockForUpdate()
                ->first();

            if (! $revision) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $revision->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            if ($revision->status === 'cancelled') {
                return;
            }
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages([
                    'revision' => 'فقط پیش‌نویس نسخه ساختار شکست قابل لغو است؛ نسخه مصوب یا تاریخی تغییر نمی‌کند.',
                ]);
            }

            DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $revisionId)
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'projects.wbs.revision.cancelled', $revisionId, [
                'project_id' => (int) $revision->project_id,
                'revision_number' => (int) $revision->revision_number,
                'change_reason' => $revision->change_reason,
            ]);
        });
    }

    public function createStage(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);

            $revision = null;
            if (isset($data['wbs_revision_id']) && $data['wbs_revision_id'] !== '') {
                $revision = DB::table('project_accounting_wbs_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('id', (int) $data['wbs_revision_id'])
                    ->lockForUpdate()
                    ->first();
            } else {
                $revision = DB::table('project_accounting_wbs_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('status', 'draft')
                    ->orderByDesc('revision_number')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $revision) {
                $anyRevision = DB::table('project_accounting_wbs_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->exists();

                if ($anyRevision) {
                    throw ValidationException::withMessages(['wbs_revision' => 'ساختار مصوب قفل است؛ ابتدا نسخه جدیدی از ساختار شکست ایجاد کنید.']);
                }

                $initialKey = 'wbs-initial-'.substr(hash('sha256', $tenant->getKey().':'.$workspace->getKey().':'.$projectId), 0, 40);
                $initialHash = hash('sha256', 'wbs-initial:'.$tenant->getKey().':'.$workspace->getKey().':'.$projectId);
                $initialId = (int) DB::table('project_accounting_wbs_revisions')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'project_id' => $projectId,
                    'based_on_revision_id' => null,
                    'revision_number' => 1,
                    'status' => 'draft',
                    'change_reason' => 'نسخه اولیه ساختار شکست پروژه',
                    'idempotency_key' => $initialKey,
                    'payload_hash' => $initialHash,
                    'created_by' => $actor->getKey(),
                    'approved_by' => null,
                    'approved_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $revision = DB::table('project_accounting_wbs_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $initialId)
                    ->first();
            }

            if (! $revision || $revision->status !== 'draft') {
                throw ValidationException::withMessages(['wbs_revision' => 'فقط نسخه پیش‌نویس ساختار شکست قابل ویرایش است.']);
            }

            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 180) {
                throw ValidationException::withMessages(['title' => 'عنوان مرحله پروژه معتبر الزامی است.']);
            }

            $parentId = isset($data['parent_stage_id']) && $data['parent_stage_id'] !== '' ? (int) $data['parent_stage_id'] : null;
            if ($parentId !== null && ! DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('wbs_revision_id', $revision->id)
                ->where('id', $parentId)
                ->where('status', 'draft')
                ->exists()) {
                throw ValidationException::withMessages(['parent_stage_id' => 'مرحله والد باید در همین نسخه پیش‌نویس و همین پروژه باشد.']);
            }

            $weight = $this->percent($data['weight_percent'] ?? '0', 'weight_percent');
            $budget = $this->decimal($data['budget_amount'] ?? '0', 'budget_amount');
            if (Decimal::compare($budget, '0') > 0 && ! $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('برای ثبت بودجه مرحله پروژه مجوز مدیریت مالی لازم است.');
            }
            $startsOn = $this->strictDate($data['planned_start_on'] ?? null, 'planned_start_on', true);
            $finishOn = $this->strictDate($data['planned_finish_on'] ?? null, 'planned_finish_on', true);
            if ($startsOn !== null && $finishOn !== null && $finishOn < $startsOn) {
                throw ValidationException::withMessages(['planned_finish_on' => 'پایان مرحله قبل از شروع آن است.']);
            }

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId,
                'wbs_revision_id' => (int) $revision->id,
                'parent_stage_id' => $parentId,
                'title' => $title,
                'weight' => $weight,
                'budget_amount' => $budget,
                'planned_start_on' => $startsOn,
                'planned_finish_on' => $finishOn,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای مرحله دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'project:'.$projectId,
                'projects.stage',
                'WBS',
                'project_accounting_stages',
                'code',
                ['project_id' => $projectId],
            );

            if (DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('wbs_revision_id', $revision->id)
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages(['code' => 'کد مرحله در همین نسخه ساختار شکست تکراری است.']);
            }

            $id = (int) DB::table('project_accounting_stages')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'wbs_revision_id' => $revision->id,
                'parent_stage_id' => $parentId,
                'code' => $code,
                'title' => $title,
                'weight_percent' => $weight,
                'budget_amount' => $budget,
                'planned_start_on' => $startsOn,
                'planned_finish_on' => $finishOn,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => 'draft',
                'approved_by' => null,
                'approved_at' => null,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant, $workspace, $actor, 'projects.stage.created', $id, [
                'wbs_revision_id' => (int) $revision->id,
                'parent_stage_id' => $parentId,
                'weight_percent' => $weight,
            ]);

            return $id;
        });
    }

    public function assignStage(
        int $workspaceId,
        int $projectId,
        int $stageId,
        User $actor,
        ?int $assigneeUserId,
    ): void {
        DB::transaction(function () use ($workspaceId, $projectId, $stageId, $actor, $assigneeUserId): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $project = $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $projectId,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            $stage = DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $stageId)
                ->lockForUpdate()
                ->first();

            if (! $stage || ! in_array((string) $stage->status, ['draft', 'approved'], true)) {
                abort(404);
            }

            $revision = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $stage->wbs_revision_id)
                ->lockForUpdate()
                ->first();

            $validDraft = $stage->status === 'draft' && $revision?->status === 'draft';
            $validApproved = $stage->status === 'approved' && $revision?->status === 'approved';
            if (! $validDraft && ! $validApproved) {
                abort(404);
            }

            $assignment = DB::table('project_accounting_stage_assignments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('stage_id', $stageId)
                ->lockForUpdate()
                ->first();

            $previousAssigneeId = $assignment === null ? null : (int) $assignment->assignee_user_id;
            if ($previousAssigneeId === $assigneeUserId) {
                return;
            }

            if ($assigneeUserId !== null) {
                $assigneeMembership = DB::table('workspace_user as memberships')
                    ->join('tenant_user as tenant_members', function ($join): void {
                        $join->on('tenant_members.tenant_id', '=', 'memberships.tenant_id')
                            ->on('tenant_members.user_id', '=', 'memberships.user_id');
                    })
                    ->join('users as assignee', 'assignee.id', '=', 'memberships.user_id')
                    ->where('memberships.tenant_id', $tenant->getKey())
                    ->where('memberships.workspace_id', $workspace->getKey())
                    ->where('memberships.user_id', $assigneeUserId)
                    ->where('memberships.status', 'active')
                    ->where('tenant_members.status', 'active')
                    ->whereNull('assignee.disabled_at')
                    ->first(['memberships.role']);

                if (! $assigneeMembership || ! $this->permissions->allows(
                    (string) $assigneeMembership->role,
                    'projects.view',
                    (int) $workspace->getKey(),
                )) {
                    throw ValidationException::withMessages([
                        'assignee_user_id' => 'مسئول باید عضو فعال همین فضای کاری و دارای مجوز مشاهده پروژه باشد.',
                    ]);
                }

                try {
                    $this->assertBranch(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $assigneeUserId,
                        (string) $assigneeMembership->role,
                        $project->branch_id !== null ? (int) $project->branch_id : null,
                    );
                } catch (AuthorizationException) {
                    throw ValidationException::withMessages([
                        'assignee_user_id' => 'مسئول باید دسترسی فعال به شعبه همین پروژه داشته باشد.',
                    ]);
                }
            }

            if ($assigneeUserId === null) {
                DB::table('project_accounting_stage_assignments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('stage_id', $stageId)
                    ->delete();
            } else {
                $values = [
                    'assignee_user_id' => $assigneeUserId,
                    'assigned_by' => $actor->getKey(),
                    'assigned_at' => now(),
                    'updated_at' => now(),
                ];

                if ($assignment === null) {
                    DB::table('project_accounting_stage_assignments')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'project_id' => $projectId,
                        'stage_id' => $stageId,
                        ...$values,
                        'created_at' => now(),
                    ]);
                } else {
                    DB::table('project_accounting_stage_assignments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('project_id', $projectId)
                        ->where('stage_id', $stageId)
                        ->update($values);
                }
            }

            $this->audit($tenant, $workspace, $actor, 'projects.stage.assignment_changed', $stageId, [
                'from_user_id' => $previousAssigneeId,
                'to_user_id' => $assigneeUserId,
            ]);
        });
    }

    public function updateStage(int $workspaceId, int $projectId, int $stageId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $projectId, $stageId, $actor, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);

            $stage = DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $stageId)
                ->lockForUpdate()
                ->first();

            if (! $stage) {
                abort(404);
            }

            $revision = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $stage->wbs_revision_id)
                ->lockForUpdate()
                ->first();

            if (! $revision || $revision->status !== 'draft' || $stage->status !== 'draft') {
                throw ValidationException::withMessages(['stage' => 'فقط مراحل نسخه پیش‌نویس قابل ویرایش هستند.']);
            }

            $code = (string) $stage->code;
            $title = array_key_exists('title', $data)
                ? trim((string) $data['title'])
                : (string) $stage->title;
            if ($title === '' || mb_strlen($title) > 180) {
                throw ValidationException::withMessages(['title' => 'عنوان مرحله پروژه معتبر الزامی است.']);
            }

            $parentId = array_key_exists('parent_stage_id', $data)
                ? (isset($data['parent_stage_id']) && $data['parent_stage_id'] !== '' ? (int) $data['parent_stage_id'] : null)
                : ($stage->parent_stage_id === null ? null : (int) $stage->parent_stage_id);
            if ($parentId === $stageId) {
                throw ValidationException::withMessages(['parent_stage_id' => 'مرحله نمی‌تواند والد خودش باشد.']);
            }
            if ($parentId !== null) {
                $parent = DB::table('project_accounting_stages')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('wbs_revision_id', $revision->id)
                    ->where('id', $parentId)
                    ->where('status', 'draft')
                    ->first(['id', 'parent_stage_id']);

                if (! $parent) {
                    throw ValidationException::withMessages(['parent_stage_id' => 'مرحله والد باید در همین نسخه پیش‌نویس باشد.']);
                }

                $cursor = $parent;
                $visited = [];
                for ($depth = 0; $cursor !== null; $depth++) {
                    if ($depth >= 100 || isset($visited[(int) $cursor->id])) {
                        throw ValidationException::withMessages(['parent_stage_id' => 'ساختار والدین دارای چرخه یا عمق غیرمجاز است.']);
                    }
                    if ((int) $cursor->id === $stageId) {
                        throw ValidationException::withMessages(['parent_stage_id' => 'انتقال مرحله به یکی از زیرمجموعه‌های خودش مجاز نیست.']);
                    }
                    $visited[(int) $cursor->id] = true;
                    $cursor = $cursor->parent_stage_id === null ? null : DB::table('project_accounting_stages')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('project_id', $projectId)
                        ->where('wbs_revision_id', $revision->id)
                        ->where('id', $cursor->parent_stage_id)
                        ->where('status', 'draft')
                        ->first(['id', 'parent_stage_id']);
                }
            }

            $weight = array_key_exists('weight_percent', $data)
                ? $this->percent($data['weight_percent'], 'weight_percent')
                : (string) $stage->weight_percent;
            $canManageFinance = $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey());
            $budget = array_key_exists('budget_amount', $data) && $canManageFinance
                ? $this->decimal($data['budget_amount'], 'budget_amount')
                : (string) $stage->budget_amount;
            $startsOn = array_key_exists('planned_start_on', $data)
                ? $this->strictDate($data['planned_start_on'], 'planned_start_on', true)
                : $stage->planned_start_on;
            $finishOn = array_key_exists('planned_finish_on', $data)
                ? $this->strictDate($data['planned_finish_on'], 'planned_finish_on', true)
                : $stage->planned_finish_on;
            if ($startsOn !== null && $finishOn !== null && $finishOn < $startsOn) {
                throw ValidationException::withMessages(['planned_finish_on' => 'پایان مرحله قبل از شروع آن است.']);
            }

            $previous = [
                'parent_stage_id' => $stage->parent_stage_id === null ? null : (int) $stage->parent_stage_id,
                'code' => (string) $stage->code,
                'title' => (string) $stage->title,
                'weight_percent' => (string) $stage->weight_percent,
                'budget_amount' => (string) $stage->budget_amount,
                'planned_start_on' => $stage->planned_start_on,
                'planned_finish_on' => $stage->planned_finish_on,
                'sort_order' => (int) $stage->sort_order,
            ];
            $next = [
                'parent_stage_id' => $parentId,
                'code' => $code,
                'title' => $title,
                'weight_percent' => $weight,
                'budget_amount' => $budget,
                'planned_start_on' => $startsOn,
                'planned_finish_on' => $finishOn,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : (int) $stage->sort_order,
            ];
            if (DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('wbs_revision_id', $revision->id)
                ->where('code', $code)
                ->where('id', '<>', $stageId)
                ->exists()) {
                throw ValidationException::withMessages(['code' => 'کد مرحله در همین نسخه ساختار شکست تکراری است.']);
            }

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId,
                'revision_id' => (int) $revision->id,
                'stage_id' => $stageId,
                'next' => $next,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_wbs_stage_changes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای تغییر دیگری در ساختار شکست استفاده شده است.']);
                }

                return;
            }

            DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('wbs_revision_id', $revision->id)
                ->where('id', $stageId)
                ->update([...$next, 'updated_at' => now()]);

            DB::table('project_accounting_wbs_stage_changes')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'wbs_revision_id' => $revision->id,
                'stage_id' => $stageId,
                'changed_by' => $actor->getKey(),
                'previous_values' => json_encode($previous, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'new_values' => json_encode($next, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $auditPrevious = $previous;
            $auditNext = $next;
            if (! $this->permissions->allows($membership->role, 'finance.view', (int) $workspace->getKey())) {
                unset($auditPrevious['budget_amount'], $auditNext['budget_amount']);
            }

            $this->audit($tenant, $workspace, $actor, 'projects.stage.updated', $stageId, [
                'revision_id' => (int) $revision->id,
                'before' => $auditPrevious,
                'after' => $auditNext,
            ]);
        });
    }

    public function approveStageWeights(int $workspaceId, int $projectId, User $actor, ?int $revisionId = null): void
    {
        DB::transaction(function () use ($workspaceId, $projectId, $actor, $revisionId): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);

            $revisionQuery = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId);
            if ($revisionId !== null) {
                $revisionQuery->where('id', $revisionId);
            } else {
                $revisionQuery->where('status', 'draft')->orderByDesc('revision_number');
            }
            $revision = $revisionQuery->lockForUpdate()->first();

            if (! $revision) {
                if ($revisionId === null && DB::table('project_accounting_wbs_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('status', 'approved')
                    ->exists()) {
                    return;
                }

                throw ValidationException::withMessages(['wbs_revision_id' => 'نسخه پیش‌نویس قابل تصویب پیدا نشد.']);
            }

            if (in_array($revision->status, ['approved', 'superseded'], true)) {
                return;
            }
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages(['wbs_revision_id' => 'این نسخه دیگر قابل تصویب نیست.']);
            }

            $leaves = DB::table('project_accounting_stages as stages')
                ->where('stages.tenant_id', $tenant->getKey())
                ->where('stages.workspace_id', $workspace->getKey())
                ->where('stages.project_id', $projectId)
                ->where('stages.wbs_revision_id', $revision->id)
                ->where('stages.status', 'draft')
                ->whereNotExists(function ($query) use ($revision): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_stages as children')
                        ->whereColumn('children.parent_stage_id', 'stages.id')
                        ->whereColumn('children.tenant_id', 'stages.tenant_id')
                        ->whereColumn('children.workspace_id', 'stages.workspace_id')
                        ->where('children.wbs_revision_id', $revision->id)
                        ->where('children.status', 'draft');
                })
                ->orderBy('stages.id')
                ->lockForUpdate()
                ->get(['stages.id', 'stages.weight_percent']);

            if ($leaves->isEmpty()) {
                throw ValidationException::withMessages(['stages' => 'برای تصویب ساختار شکست، دست‌کم یک مرحله نهایی لازم است.']);
            }

            $totalWeight = '0.0000';
            foreach ($leaves as $leaf) {
                $totalWeight = Decimal::add($totalWeight, (string) $leaf->weight_percent);
            }

            if (Decimal::compare($totalWeight, '100.0000') !== 0) {
                throw ValidationException::withMessages(['weight_percent' => 'مجموع وزن مراحل نهایی باید دقیقاً ۱۰۰ درصد باشد.']);
            }

            DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('wbs_revision_id', $revision->id)
                ->where('status', 'draft')
                ->update([
                    'status' => 'approved',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('status', 'approved')
                ->where('id', '<>', $revision->id)
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('status', 'approved')
                ->where('wbs_revision_id', '<>', $revision->id)
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $revision->id)
                ->update([
                    'status' => 'approved',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            foreach ($leaves as $leaf) {
                $this->audit($tenant, $workspace, $actor, 'projects.stage.approved', (int) $leaf->id, [
                    'revision_id' => (int) $revision->id,
                    'weight_percent' => (string) $leaf->weight_percent,
                ]);
            }

            $this->audit($tenant, $workspace, $actor, 'projects.wbs.revision.approved', (int) $revision->id, [
                'revision_number' => (int) $revision->revision_number,
                'based_on_revision_id' => $revision->based_on_revision_id,
                'leaf_count' => $leaves->count(),
                'total_weight_percent' => $totalWeight,
            ]);
        });
    }

    public function submitProgressReport(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $correctionOfId = isset($data['correction_of_id']) && $data['correction_of_id'] !== ''
                ? (int) $data['correction_of_id']
                : null;
            $periodStart = $this->strictDate($data['period_start'] ?? null, 'period_start');
            $periodEnd = $this->strictDate($data['period_end'] ?? null, 'period_end');
            if ($periodStart === null || $periodEnd === null || $periodEnd < $periodStart) {
                throw ValidationException::withMessages(['period_end' => 'بازه گزارش پیشرفت معتبر نیست.']);
            }

            if ($correctionOfId !== null) {
                $sourceReport = DB::table('project_accounting_progress_reports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('id', $correctionOfId)
                    ->lockForUpdate()
                    ->first();

                if (! $sourceReport || $sourceReport->status !== 'rejected') {
                    throw ValidationException::withMessages([
                        'correction_of_id' => 'گزارش مبنای اصلاح باید در همین پروژه و در وضعیت برگشت‌خورده برای اصلاح باشد.',
                    ]);
                }

                $existingCorrection = DB::table('project_accounting_progress_reports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('correction_of_id', $correctionOfId)
                    ->where('idempotency_key', '<>', $key)
                    ->exists();

                if ($existingCorrection) {
                    throw ValidationException::withMessages([
                        'correction_of_id' => 'برای این گزارش برگشتی قبلاً یک گزارش اصلاحی ثبت شده است؛ در صورت برگشت گزارش اصلاحی، همان را مبنای اصلاح بعدی قرار دهید.',
                    ]);
                }
            }

            $wbsRevision = DB::table('project_accounting_wbs_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('status', 'approved')
                ->orderByDesc('revision_number')
                ->lockForUpdate()
                ->first();

            if (! $wbsRevision) {
                throw ValidationException::withMessages(['wbs_revision' => 'پیش از ثبت گزارش، نسخه‌ای از ساختار شکست را تصویب کنید.']);
            }

            $stages = DB::table('project_accounting_stages as stages')
                ->where('stages.tenant_id', $tenant->getKey())
                ->where('stages.workspace_id', $workspace->getKey())
                ->where('stages.project_id', $projectId)
                ->where('stages.wbs_revision_id', $wbsRevision->id)
                ->where('stages.status', 'approved')
                ->whereNotExists(function ($query) use ($wbsRevision): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_stages as children')
                        ->whereColumn('children.parent_stage_id', 'stages.id')
                        ->whereColumn('children.tenant_id', 'stages.tenant_id')
                        ->whereColumn('children.workspace_id', 'stages.workspace_id')
                        ->where('children.wbs_revision_id', $wbsRevision->id)
                        ->where('children.status', 'approved');
                })
                ->orderBy('stages.id')
                ->lockForUpdate()
                ->get(['stages.id']);

            $items = $data['items'] ?? [];
            if ($stages->isEmpty() || ! is_array($items) || count($items) !== $stages->count()) {
                throw ValidationException::withMessages(['items' => 'گزارش باید برای همه مراحل نهاییِ دارای وزن مصوب، داده پیشرفت داشته باشد.']);
            }

            $stageIds = $stages->pluck('id')->map(fn ($id) => (int) $id)->all();
            $normalizedItems = [];
            $seen = [];
            foreach ($items as $index => $item) {
                $stageId = (int) ($item['stage_id'] ?? 0);
                if (! in_array($stageId, $stageIds, true) || isset($seen[$stageId])) {
                    throw ValidationException::withMessages(['items.'.$index.'.stage_id' => 'مرحله تکراری یا خارج از ساختار مصوب انتخاب شده است.']);
                }
                $seen[$stageId] = true;
                $physical = $this->percent($item['physical_progress_percent'] ?? null, 'items.'.$index.'.physical_progress_percent');
                $financial = $this->percent($item['financial_progress_percent'] ?? '0', 'items.'.$index.'.financial_progress_percent');
                $normalizedItems[] = [
                    'stage_id' => $stageId,
                    'physical_progress_percent' => $physical,
                    'financial_progress_percent' => $financial,
                    'notes' => filled($item['notes'] ?? null) ? trim((string) $item['notes']) : null,
                ];
            }

            $reportNumber = 'PROG-'.strtoupper(substr(hash('sha256', $workspace->getKey().':'.$key), 0, 12));
            $hash = hash('sha256', json_encode([
                'project_id' => $projectId,
                'correction_of_id' => $correctionOfId,
                'wbs_revision_id' => (int) $wbsRevision->id,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'summary' => trim((string) ($data['summary'] ?? '')),
                'items' => $normalizedItems,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_progress_reports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای گزارش پیشرفت دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $reportId = (int) DB::table('project_accounting_progress_reports')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'correction_of_id' => $correctionOfId,
                'wbs_revision_id' => $wbsRevision->id,
                'report_number' => $reportNumber,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'summary' => filled($data['summary'] ?? null) ? trim((string) $data['summary']) : null,
                'status' => 'submitted',
                'weighted_physical_progress' => null,
                'weighted_financial_progress' => null,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'submitted_by' => $actor->getKey(),
                'approved_by' => null,
                'submitted_at' => now(),
                'approved_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedItems as $item) {
                DB::table('project_accounting_progress_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'progress_report_id' => $reportId,
                    'project_id' => $projectId,
                    'wbs_revision_id' => $wbsRevision->id,
                    ...$item,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->projectEvent($tenant, $workspace, $actor, $projectId, 'progress_submitted', $key, [
                'report_id' => $reportId,
                'report_number' => $reportNumber,
                'correction_of_id' => $correctionOfId,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.progress.submitted', $reportId, [
                'report_number' => $reportNumber,
                'correction_of_id' => $correctionOfId,
                'item_count' => count($normalizedItems),
            ]);

            return $reportId;
        });
    }

    public function rejectProgressReport(int $workspaceId, int $reportId, User $actor, string $reason): void
    {
        DB::transaction(function () use ($workspaceId, $reportId, $actor, $reason): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $report = DB::table('project_accounting_progress_reports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reportId)
                ->lockForUpdate()
                ->first();

            if (! $report) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $report->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            $normalizedReason = trim($reason);
            if ($normalizedReason === '' || mb_strlen($normalizedReason) > 1000) {
                throw ValidationException::withMessages([
                    'rejection_reason' => 'دلیل برگشت گزارش پیشرفت الزامی و حداکثر ۱۰۰۰ نویسه است.',
                ]);
            }

            if ($report->status === 'rejected') {
                if (hash_equals((string) $report->rejection_reason, $normalizedReason)) {
                    return;
                }

                throw ValidationException::withMessages([
                    'report' => 'این گزارش قبلاً با دلیل دیگری برگشت داده شده است؛ گزارش اولیه قابل بازنویسی نیست.',
                ]);
            }
            if ($report->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'report' => 'فقط گزارش ارسال‌شده و تأییدنشده قابل برگشت است.',
                ]);
            }

            DB::table('project_accounting_progress_reports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reportId)
                ->update([
                    'status' => 'rejected',
                    'rejected_by' => $actor->getKey(),
                    'rejected_at' => now(),
                    'rejection_reason' => $normalizedReason,
                    'updated_at' => now(),
                ]);

            $this->projectEvent($tenant, $workspace, $actor, (int) $report->project_id, 'progress_rejected', (string) $report->idempotency_key, [
                'report_id' => $reportId,
                'rejection_reason' => $normalizedReason,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.progress.rejected', $reportId, [
                'report_number' => (string) $report->report_number,
                'rejection_reason' => $normalizedReason,
            ]);
        });
    }

    public function approveProgressReport(int $workspaceId, int $reportId, User $actor): array
    {
        return DB::transaction(function () use ($workspaceId, $reportId, $actor): array {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $report = DB::table('project_accounting_progress_reports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reportId)
                ->lockForUpdate()
                ->first();

            if (! $report) {
                abort(404);
            }
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $report->project_id, true, $actor, (string) $membership->role, true);

            if ($report->status === 'approved') {
                // Keep the approval response stable across SQLite and MySQL DECIMAL casting.
                return [
                    'report_id' => $reportId,
                    'physical_progress' => Decimal::add('0.0000', (string) $report->weighted_physical_progress),
                    'financial_progress' => Decimal::add('0.0000', (string) $report->weighted_financial_progress),
                ];
            }
            if ($report->status !== 'submitted') {
                throw ValidationException::withMessages(['report' => 'فقط گزارش ارسال‌شده و تأییدنشده قابل تصویب است.']);
            }

            if ($report->wbs_revision_id === null) {
                throw ValidationException::withMessages(['wbs_revision' => 'نسخه ساختار شکست این گزارش مشخص نیست؛ برای حفظ صحت سوابق، تصویب آن متوقف شد.']);
            }

            $stages = DB::table('project_accounting_stages as stages')
                ->join('project_accounting_progress_items as items', function ($join) use ($reportId): void {
                    $join->on('items.stage_id', '=', 'stages.id')
                        ->on('items.tenant_id', '=', 'stages.tenant_id')
                        ->on('items.workspace_id', '=', 'stages.workspace_id')
                        ->where('items.progress_report_id', '=', $reportId)
                        ->whereColumn('items.project_id', '=', 'stages.project_id')
                        ->whereColumn('items.wbs_revision_id', '=', 'stages.wbs_revision_id');
                })
                ->where('stages.tenant_id', $tenant->getKey())
                ->where('stages.workspace_id', $workspace->getKey())
                ->where('stages.project_id', $report->project_id)
                ->where('stages.wbs_revision_id', $report->wbs_revision_id)
                ->where('items.project_id', $report->project_id)
                ->where('items.wbs_revision_id', $report->wbs_revision_id)
                ->whereIn('stages.status', ['approved', 'superseded'])
                ->whereNotExists(function ($query) use ($report): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_stages as children')
                        ->whereColumn('children.parent_stage_id', 'stages.id')
                        ->whereColumn('children.tenant_id', 'stages.tenant_id')
                        ->whereColumn('children.workspace_id', 'stages.workspace_id')
                        ->where('children.wbs_revision_id', $report->wbs_revision_id)
                        ->whereIn('children.status', ['approved', 'superseded']);
                })
                ->lockForUpdate()
                ->get([
                    'stages.id',
                    'stages.weight_percent',
                    'items.physical_progress_percent',
                    'items.financial_progress_percent',
                ]);

            $allLeafCount = DB::table('project_accounting_stages as stages')
                ->where('stages.tenant_id', $tenant->getKey())
                ->where('stages.workspace_id', $workspace->getKey())
                ->where('stages.project_id', $report->project_id)
                ->where('stages.wbs_revision_id', $report->wbs_revision_id)
                ->whereIn('stages.status', ['approved', 'superseded'])
                ->whereNotExists(function ($query) use ($report): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_stages as children')
                        ->whereColumn('children.parent_stage_id', 'stages.id')
                        ->whereColumn('children.tenant_id', 'stages.tenant_id')
                        ->whereColumn('children.workspace_id', 'stages.workspace_id')
                        ->where('children.wbs_revision_id', $report->wbs_revision_id)
                        ->whereIn('children.status', ['approved', 'superseded']);
                })
                ->count();

            if ($stages->isEmpty() || $stages->count() !== $allLeafCount) {
                throw ValidationException::withMessages(['items' => 'گزارش باید تمام مراحل نهایی مصوب را پوشش دهد.']);
            }

            $physical = '0.0000';
            $financial = '0.0000';
            $weightTotal = '0.0000';
            foreach ($stages as $stage) {
                $weight = (string) $stage->weight_percent;
                $weightTotal = Decimal::add($weightTotal, $weight);
                $physical = Decimal::add($physical, $this->percentOf($weight, (string) $stage->physical_progress_percent));
                $financial = Decimal::add($financial, $this->percentOf($weight, (string) $stage->financial_progress_percent));
            }

            if (Decimal::compare($weightTotal, '100.0000') !== 0) {
                throw ValidationException::withMessages(['weight_percent' => 'وزن مراحل نهایی دیگر برابر ۱۰۰ درصد نیست؛ ساختار را دوباره تصویب کنید.']);
            }

            DB::table('project_accounting_progress_reports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reportId)
                ->update([
                    'status' => 'approved',
                    'weighted_physical_progress' => $physical,
                    'weighted_financial_progress' => $financial,
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->projectEvent($tenant, $workspace, $actor, (int) $report->project_id, 'progress_approved', (string) $report->idempotency_key, [
                'report_id' => $reportId,
                'weighted_physical_progress' => $physical,
                'weighted_financial_progress' => $financial,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.progress.approved', $reportId, [
                'report_number' => (string) $report->report_number,
                'weighted_progress' => $physical,
            ]);

            return [
                'report_id' => $reportId,
                'physical_progress' => $physical,
                'financial_progress' => $financial,
            ];
        });
    }

    public function createDailyLog(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $logDate = $this->strictDate($data['log_date'] ?? null, 'log_date');
            $description = trim((string) ($data['work_description'] ?? ''));
            if ($logDate === '' || $description === '' || mb_strlen($description) > 10000) {
                throw ValidationException::withMessages(['work_description' => 'تاریخ و شرح کار روزانه الزامی است.']);
            }

            $stageId = isset($data['stage_id']) && $data['stage_id'] !== '' ? (int) $data['stage_id'] : null;
            if ($stageId !== null && ! DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $stageId)
                ->exists()) {
                throw ValidationException::withMessages(['stage_id' => 'مرحله متعلق به همین پروژه نیست.']);
            }

            $workforce = (int) ($data['workforce_count'] ?? 0);
            if ($workforce < 0 || $workforce > 100000) {
                throw ValidationException::withMessages(['workforce_count' => 'تعداد نیروی کار معتبر نیست.']);
            }

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId, 'stage_id' => $stageId,
                'log_date' => $logDate, 'work_description' => $description,
                'issues' => trim((string) ($data['issues'] ?? '')),
                'weather' => trim((string) ($data['weather'] ?? '')),
                'workforce_count' => $workforce,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_daily_logs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای گزارش روزانه دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('project_accounting_daily_logs')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'stage_id' => $stageId,
                'log_date' => $logDate,
                'work_description' => $description,
                'issues' => filled($data['issues'] ?? null) ? trim((string) $data['issues']) : null,
                'weather' => filled($data['weather'] ?? null) ? trim((string) $data['weather']) : null,
                'workforce_count' => $workforce,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->projectEvent($tenant, $workspace, $actor, $projectId, 'daily_log_created', $key, ['log_id' => $id]);
            $this->audit($tenant, $workspace, $actor, 'projects.daily_log.created', $id, [
                'stage_scoped' => $stageId !== null,
                'workforce_count' => $workforce,
            ]);

            return $id;
        });
    }

    private function createAllocation(
        $tenant,
        Workspace $workspace,
        User $actor,
        int $projectId,
        int $ledgerEntryId,
        string $type,
        string $amount,
        string $currency,
        string $key,
        ?int $reversesAllocationId = null,
    ): int {
        if (! in_array($type, ['income', 'expense', 'reversal'], true)) {
            throw ValidationException::withMessages(['allocation_type' => 'نوع تخصیص سند مالی معتبر نیست.']);
        }

        $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId);
        if (strtoupper((string) $project->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages(['currency' => 'ارز تخصیص باید با ارز پایه پروژه یکسان باشد.']);
        }

        $entry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $ledgerEntryId)
            ->lockForUpdate()
            ->first();

        if (! $entry || strtoupper((string) $entry->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages(['ledger_entry_id' => 'سند دفترکل در همین فضای کاری یا با همین ارز یافت نشد.']);
        }

        if ($type === 'income' && ! in_array($entry->type, ['income', 'journal'], true)) {
            throw ValidationException::withMessages(['allocation_type' => 'فقط سند درآمد یا سند مرکب متوازن برای تخصیص درآمدی قابل انتخاب است.']);
        }
        if ($type === 'expense' && ! in_array($entry->type, ['expense', 'journal'], true)) {
            throw ValidationException::withMessages(['allocation_type' => 'فقط سند هزینه یا سند مرکب متوازن برای تخصیص هزینه‌ای قابل انتخاب است.']);
        }
        if ($type !== 'reversal' && ! in_array($entry->type, ['income', 'expense', 'journal'], true)) {
            throw ValidationException::withMessages(['ledger_entry_id' => 'سند انتقال یا ثبت معکوس را نمی‌توان مستقیماً به درآمد یا هزینه پروژه تخصیص داد.']);
        }

        $amount = $this->decimal($amount, 'allocated_amount', false);
        if ($type === 'reversal' && $reversesAllocationId !== null) {
            $originalAllocation = DB::table('project_accounting_ledger_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $reversesAllocationId)
                ->whereIn('allocation_type', ['income', 'expense'])
                ->first();
            if (! $originalAllocation || (int) $entry->reversal_of_id !== (int) $originalAllocation->ledger_entry_id
                || Decimal::compare($amount, (string) $originalAllocation->allocated_amount) !== 0) {
                throw ValidationException::withMessages(['reverses_allocation_id' => 'تخصیص معکوس با سند مالی اصلی منطبق نیست.']);
            }
        }

        $hash = hash('sha256', json_encode([
            'project_id' => $projectId, 'ledger_entry_id' => $ledgerEntryId,
            'type' => $type, 'amount' => $amount, 'currency' => $currency,
            'reverses_allocation_id' => $reversesAllocationId,
        ], JSON_THROW_ON_ERROR));

        $existing = DB::table('project_accounting_ledger_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $key)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if (! hash_equals((string) $existing->payload_hash, $hash)) {
                throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای تخصیص مالی دیگری استفاده شده است.']);
            }

            return (int) $existing->id;
        }

        if ($type !== 'reversal') {
            $allocated = (string) DB::table('project_accounting_ledger_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('ledger_entry_id', $ledgerEntryId)
                ->whereIn('allocation_type', ['income', 'expense'])
                ->sum('allocated_amount');

            if (Decimal::compare(Decimal::add($allocated, $amount), (string) $entry->amount) > 0) {
                throw ValidationException::withMessages(['allocated_amount' => 'مجموع تخصیص‌های پروژه از مبلغ سند دفترکل بیشتر می‌شود.']);
            }
        }

        $id = (int) DB::table('project_accounting_ledger_allocations')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'ledger_entry_id' => $ledgerEntryId,
            'reverses_allocation_id' => $reversesAllocationId,
            'allocation_type' => $type,
            'allocated_amount' => $amount,
            'currency' => strtoupper($currency),
            'idempotency_key' => $key,
            'payload_hash' => $hash,
            'created_by' => $actor->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($type !== 'reversal') {
            $this->projectEvent($tenant, $workspace, $actor, $projectId, 'ledger_allocated', $key, [
                'allocation_id' => $id,
                'ledger_entry_id' => $ledgerEntryId,
                'allocation_type' => $type,
                'allocated_amount' => $amount,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.ledger.allocated', $id, [
                'allocation_type' => $type,
                'allocated_amount' => $amount,
                'currency' => strtoupper($currency),
            ]);
        }

        return $id;
    }

    public function allocateLedgerEntry(int $workspaceId, int $projectId, int $ledgerEntryId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $ledgerEntryId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $type = (string) ($data['allocation_type'] ?? '');
            $amount = $this->decimal($data['allocated_amount'] ?? null, 'allocated_amount', false);
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            if (! in_array($type, ['income', 'expense'], true) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw ValidationException::withMessages(['allocation_type' => 'نوع تخصیص یا ارز معتبر نیست.']);
            }

            return $this->createAllocation($tenant, $workspace, $actor, $projectId, $ledgerEntryId, $type, $amount, $currency, $key);
        });
    }

    public function recordProjectTransaction(int $workspaceId, int $projectId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $type = (string) ($data['type'] ?? '');
            if (! in_array($type, ['income', 'expense'], true)) {
                throw ValidationException::withMessages(['type' => 'نوع سند مالی پروژه باید درآمد یا هزینه باشد.']);
            }

            if (strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $project->currency)) {
                throw ValidationException::withMessages(['currency' => 'ارز تراکنش باید با ارز پایه پروژه یکسان باشد.']);
            }
            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => $type,
                'amount' => $this->decimal($data['amount'] ?? null, 'amount', false),
                'currency' => strtoupper((string) ($data['currency'] ?? '')),
                'financial_account_id' => (int) ($data['financial_account_id'] ?? 0),
                'category_id' => (int) ($data['category_id'] ?? 0),
                'cost_center_id' => $project->cost_center_id,
                'branch_id' => $project->branch_id,
                'description' => 'پروژه '.$project->code.' · '.trim((string) ($data['description'] ?? '')),
                'occurred_at' => $data['occurred_at'] ?? now(),
                'idempotency_key' => 'project-txn-'.substr(hash('sha256', $key), 0, 48),
            ]);

            $this->createAllocation(
                $tenant,
                $workspace,
                $actor,
                $projectId,
                (int) $entry->getKey(),
                $type,
                (string) $entry->amount,
                (string) $entry->currency,
                'project-alloc-'.substr(hash('sha256', $key), 0, 48),
            );

            return (int) $entry->getKey();
        });
    }

    public function createValuation(int $workspaceId, int $projectId, int $contractId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $projectId, $contractId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('id', $contractId)
                ->lockForUpdate()
                ->first();

            $existingRetryCandidate = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            $hasMatchingExistingRetry = $existingRetryCandidate !== null
                && (int) $existingRetryCandidate->contract_id === $contractId;

            if (! $contract) {
                throw ValidationException::withMessages(['contract_id' => 'قرارداد معتبر همین پروژه انتخاب کنید.']);
            }
            $contractIsActive = $contract->status === 'active';

            $correctionId = isset($data['correction_of_id']) && $data['correction_of_id'] !== ''
                ? (int) $data['correction_of_id']
                : null;
            $sourceValuation = null;

            if ($correctionId !== null) {
                $sourceValuation = DB::table('project_accounting_valuations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('contract_id', $contractId)
                    ->where('id', $correctionId)
                    ->where('status', 'approved')
                    ->lockForUpdate()
                    ->first();

                if (! $sourceValuation
                    || Decimal::compare((string) $sourceValuation->received_amount, '0') > 0
                    || ! $sourceValuation->journal_entry_id) {
                    throw ValidationException::withMessages(['correction_of_id' => 'اصلاح فقط برای آخرین صورت‌وضعیت تأییدشده و تسویه‌نشده زنجیره مجاز است.']);
                }

                $existingCorrectionId = $hasMatchingExistingRetry
                    && (int) ($existingRetryCandidate->correction_of_id ?? 0) === $correctionId
                    ? (int) $existingRetryCandidate->id
                    : null;
                $hasActiveCorrection = DB::table('project_accounting_valuations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('correction_of_id', $correctionId)
                    ->whereIn('status', ['draft', 'approved', 'partially_paid', 'settled'])
                    ->when($existingCorrectionId !== null, fn ($query) => $query->where('id', '<>', $existingCorrectionId))
                    ->exists();

                if ($hasActiveCorrection) {
                    throw ValidationException::withMessages([
                        'correction_of_id' => 'این صورت‌وضعیت در حال حاضر یک اصلاحیه فعال دارد؛ ابتدا اصلاحیه موجود را لغو یا تعیین تکلیف کنید.',
                    ]);
                }

                $revisionId = (int) $sourceValuation->contract_revision_id;
                if (isset($data['contract_revision_id']) && (int) $data['contract_revision_id'] !== $revisionId) {
                    throw ValidationException::withMessages(['contract_revision_id' => 'صورت‌وضعیت اصلاحی باید به همان نسخه قرارداد اصلی متصل بماند.']);
                }
            } else {
                $revisionId = isset($data['contract_revision_id'])
                    ? (int) $data['contract_revision_id']
                    : ($hasMatchingExistingRetry
                        ? (int) $existingRetryCandidate->contract_revision_id
                        : (int) DB::table('project_accounting_contract_revisions')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('contract_id', $contractId)
                            ->where('status', 'approved')
                            ->orderByDesc('revision_number')
                            ->value('id'));
            }

            $revision = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('id', $revisionId)
                ->whereIn('status', ['approved', 'superseded'])
                ->lockForUpdate()
                ->first();

            if (! $revision) {
                throw ValidationException::withMessages(['contract_revision_id' => 'نسخه تأییدشده قرارداد یافت نشد.']);
            }
            if (strtoupper((string) $revision->currency) !== strtoupper((string) $project->currency)) {
                throw ValidationException::withMessages(['currency' => 'ارز نسخه قرارداد و پروژه باید یکسان باشد.']);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);
            if (! $organization || strtoupper((string) $organization->currency) !== strtoupper((string) $revision->currency)) {
                throw ValidationException::withMessages(['currency' => 'ارز سازمان و نسخه قرارداد باید یکسان باشد.']);
            }
            $currencyPrecision = (int) ($organization->currency_precision ?? 2);
            $roundingMode = (string) ($organization->rounding_mode ?? 'half_up');

            $type = (string) ($data['valuation_type'] ?? 'interim');
            if (! in_array($type, ['interim', 'final'], true)) {
                throw ValidationException::withMessages(['valuation_type' => 'نوع صورت‌وضعیت باید موقت یا قطعی باشد.']);
            }

            $periodStart = $this->strictDate($data['period_start'] ?? null, 'period_start');
            $periodEnd = $this->strictDate($data['period_end'] ?? null, 'period_end');
            $dueOn = $this->strictDate($data['due_on'] ?? null, 'due_on', true);
            if ($periodStart === null || $periodEnd === null || $periodEnd < $periodStart) {
                throw ValidationException::withMessages(['period_end' => 'بازه صورت‌وضعیت معتبر نیست.']);
            }

            $lines = $data['items'] ?? [];
            if (! is_array($lines) || count($lines) < 1 || count($lines) > 200) {
                throw ValidationException::withMessages(['items' => 'صورت‌وضعیت باید حداقل یک و حداکثر دویست ردیف داشته باشد.']);
            }

            $normalizedItems = [];
            $milestoneTotals = [];
            $gross = '0.0000';
            foreach ($lines as $index => $line) {
                $description = trim((string) ($line['description'] ?? ''));
                if ($description === '' || mb_strlen($description) > 255) {
                    throw ValidationException::withMessages(['items.'.$index.'.description' => 'شرح ردیف صورت‌وضعیت الزامی است.']);
                }
                $quantity = $this->decimal($line['quantity'] ?? '1', 'items.'.$index.'.quantity', false);
                $unitRate = $this->decimal($line['unit_rate'] ?? null, 'items.'.$index.'.unit_rate');
                $amount = $this->currencyPolicy->normalize(
                    Decimal::multiply($quantity, $unitRate),
                    $currencyPrecision,
                    $roundingMode,
                );
                $stageId = isset($line['stage_id']) && $line['stage_id'] !== '' ? (int) $line['stage_id'] : null;
                if ($stageId !== null && ! DB::table('project_accounting_stages')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('id', $stageId)
                    ->whereIn('status', ($correctionId !== null || $hasMatchingExistingRetry) ? ['approved', 'superseded'] : ['approved'])
                    ->exists()) {
                    throw ValidationException::withMessages(['items.'.$index.'.stage_id' => 'مرحله صورت‌وضعیت معتبر یا تصویب‌شده نیست.']);
                }
                $milestoneId = isset($line['contract_milestone_id']) && $line['contract_milestone_id'] !== ''
                    ? (int) $line['contract_milestone_id']
                    : null;

                if ($milestoneId !== null) {
                    $milestoneExists = DB::table('project_accounting_contract_milestones')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('contract_revision_id', $revisionId)
                        ->where('id', $milestoneId)
                        ->exists();

                    if (! $milestoneExists) {
                        throw ValidationException::withMessages([
                            'items.'.$index.'.contract_milestone_id' => 'مرحله پرداخت باید متعلق به همین نسخه تأییدشده قرارداد باشد.',
                        ]);
                    }

                    $milestoneTotals[$milestoneId] = Decimal::add(
                        $milestoneTotals[$milestoneId] ?? '0.0000',
                        $amount,
                    );
                }

                $normalizedItems[] = [
                    'stage_id' => $stageId,
                    'contract_milestone_id' => $milestoneId,
                    'description' => $description,
                    'quantity' => $quantity,
                    'unit_rate' => $unitRate,
                    'amount' => $amount,
                ];
                $gross = Decimal::add($gross, $amount);
            }

            if (Decimal::compare($gross, '0') <= 0) {
                throw ValidationException::withMessages(['items' => 'مبلغ ناخالص صورت‌وضعیت باید بزرگ‌تر از صفر باشد.']);
            }

            $deductionsInput = $this->decimal($data['deductions_amount'] ?? '0', 'deductions_amount');
            $deductions = $this->currencyPolicy->normalize(
                $deductionsInput,
                $currencyPrecision,
                $roundingMode,
            );
            if (Decimal::compare($deductionsInput, '0') > 0
                && Decimal::compare($deductions, '0') <= 0) {
                throw ValidationException::withMessages([
                    'deductions_amount' => 'مبلغ کسورات پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            // Resolve an idempotent retry before re-evaluating current cumulative
            // caps. Later valuations or amendments must not invalidate an operation
            // that already committed under the same key and payload.
            $existingRetry = $existingRetryCandidate;

            if ($existingRetry) {
                $requestedAdvanceInput = isset($data['advance_recovery'])
                    ? $this->decimal($data['advance_recovery'], 'advance_recovery')
                    : null;
                $requestedRetentionInput = isset($data['retention_amount'])
                    ? $this->decimal($data['retention_amount'], 'retention_amount')
                    : null;

                $explicitAmountsMatch = true;
                if ($requestedAdvanceInput !== null) {
                    $requestedAdvance = $this->currencyPolicy->normalize(
                        $requestedAdvanceInput,
                        $currencyPrecision,
                        $roundingMode,
                    );
                    if (Decimal::compare($requestedAdvanceInput, '0') > 0
                        && Decimal::compare($requestedAdvance, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'advance_recovery' => 'مبلغ استهلاک پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                        ]);
                    }
                    $explicitAmountsMatch = $explicitAmountsMatch
                        && Decimal::compare($requestedAdvance, (string) $existingRetry->advance_recovery) === 0;
                }

                if ($requestedRetentionInput !== null) {
                    $requestedRetention = $this->currencyPolicy->normalize(
                        $requestedRetentionInput,
                        $currencyPrecision,
                        $roundingMode,
                    );
                    if (Decimal::compare($requestedRetentionInput, '0') > 0
                        && Decimal::compare($requestedRetention, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'retention_amount' => 'مبلغ سپرده پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                        ]);
                    }
                    $explicitAmountsMatch = $explicitAmountsMatch
                        && Decimal::compare($requestedRetention, (string) $existingRetry->retention_amount) === 0;
                }

                $retryRevisionId = $revisionId;
                if ($correctionId === null && ! isset($data['contract_revision_id'])) {
                    $retryRevisionId = (int) $existingRetry->contract_revision_id;
                }
                $retryRevision = $retryRevisionId === $revisionId
                    ? $revision
                    : DB::table('project_accounting_contract_revisions')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('contract_id', $contractId)
                        ->where('id', $retryRevisionId)
                        ->whereIn('status', ['approved', 'superseded'])
                        ->first();

                // SQLite may return DECIMAL columns without their declared scale.
                // Canonicalize persisted values before rebuilding the idempotency hash.
                $existingAdvance = Decimal::add('0.0000', (string) $existingRetry->advance_recovery);
                $existingRetention = Decimal::add('0.0000', (string) $existingRetry->retention_amount);
                $existingNet = Decimal::subtract(
                    $gross,
                    Decimal::add(Decimal::add($existingAdvance, $existingRetention), $deductions),
                );
                $retryHash = hash('sha256', json_encode([
                    'project_id' => $projectId,
                    'contract_id' => $contractId,
                    'revision_id' => $retryRevisionId,
                    'type' => $type,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'gross' => $gross,
                    'advance' => $existingAdvance,
                    'retention' => $existingRetention,
                    'deductions' => $deductions,
                    'net' => $existingNet,
                    'items' => $normalizedItems,
                    'correction_of_id' => $correctionId,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                $identityMatches = (int) $existingRetry->project_id === $projectId
                    && (int) $existingRetry->contract_id === $contractId
                    && $retryRevision !== null
                    && (int) $existingRetry->contract_revision_id === $retryRevisionId
                    && (string) $existingRetry->valuation_type === $type
                    && (string) $existingRetry->period_start === $periodStart
                    && (string) $existingRetry->period_end === $periodEnd
                    && (string) ($existingRetry->due_on ?? '') === (string) ($dueOn ?? '')
                    && strtoupper((string) $existingRetry->currency) === strtoupper((string) ($retryRevision?->currency ?? ''))
                    && ($existingRetry->correction_of_id === null
                        ? null
                        : (int) $existingRetry->correction_of_id) === $correctionId
                    && Decimal::compare((string) $existingRetry->gross_amount, $gross) === 0
                    && Decimal::compare((string) $existingRetry->deductions_amount, $deductions) === 0
                    && Decimal::compare((string) $existingRetry->net_amount, $existingNet) === 0;

                if (! $identityMatches
                    || ! $explicitAmountsMatch
                    || ! hash_equals((string) $existingRetry->payload_hash, $retryHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای صورت‌وضعیت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingRetry->id;
            }

            if (! $contractIsActive) {
                throw ValidationException::withMessages(['contract_id' => 'قرارداد فعال همین پروژه انتخاب کنید.']);
            }

            if ($correctionId === null) {
                $latestApprovedRevisionId = (int) DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contractId)
                    ->where('status', 'approved')
                    ->orderByDesc('revision_number')
                    ->value('id');

                if ($revision->status !== 'approved' || $latestApprovedRevisionId !== $revisionId) {
                    throw ValidationException::withMessages([
                        'contract_revision_id' => 'صورت‌وضعیت جدید باید بر اساس آخرین نسخه مصوب قرارداد ثبت شود.',
                    ]);
                }
            }

            $alreadyValued = DB::table('project_accounting_valuations as valuations')
                ->where('valuations.tenant_id', $tenant->getKey())
                ->where('valuations.workspace_id', $workspace->getKey())
                ->where('valuations.contract_id', $contractId)
                ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                ->where('valuations.idempotency_key', '<>', $key)
                ->when($correctionId !== null, fn ($query) => $query->where('valuations.id', '<>', $correctionId))
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_valuations as corrections')
                        ->where('corrections.tenant_id', $tenant->getKey())
                        ->where('corrections.workspace_id', $workspace->getKey())
                        ->whereColumn('corrections.correction_of_id', 'valuations.id')
                        ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                })
                ->sum('valuations.gross_amount');
            $alreadyValued = $this->currencyPolicy->normalize(
                $alreadyValued,
                $currencyPrecision,
                $roundingMode,
            );
            $contractCapAmount = (string) $revision->contract_amount;
            if ($correctionId !== null) {
                $currentRevisionAmount = DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contractId)
                    ->where('status', 'approved')
                    ->orderByDesc('revision_number')
                    ->value('contract_amount');

                if ($currentRevisionAmount !== null) {
                    $contractCapAmount = (string) $currentRevisionAmount;
                }
            }
            $contractCap = $this->currencyPolicy->normalize(
                $contractCapAmount,
                $currencyPrecision,
                $roundingMode,
            );
            if (Decimal::compare(Decimal::add($alreadyValued, $gross), $contractCap) > 0) {
                throw ValidationException::withMessages([
                    'items' => 'مجموع صورت‌وضعیت‌های ثبت‌شده و این صورت‌وضعیت از مبلغ کامل نسخه قرارداد بیشتر می‌شود.',
                ]);
            }

            // A contract revision stores the complete revised contract amount, not an
            // incremental amendment amount. The current revision therefore defines the
            // cumulative advance cap; recoveries reserved or posted against every earlier
            // approved/superseded revision consume that cap. Cancelled drafts are excluded
            // and a correction replaces its source valuation in the same calculation.
            // Outstanding advance allowance carries forward across approved and superseded revisions.
            $advanceCapAmount = (string) $revision->contract_amount;
            $advanceCapPercent = (string) $revision->advance_percent;
            $advanceCapRevisionNumber = (int) $revision->revision_number;
            if ($correctionId !== null) {
                $currentRevision = DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contractId)
                    ->where('status', 'approved')
                    ->orderByDesc('revision_number')
                    ->first(['revision_number', 'contract_amount', 'advance_percent']);

                if ($currentRevision) {
                    $advanceCapAmount = (string) $currentRevision->contract_amount;
                    $advanceCapPercent = (string) $currentRevision->advance_percent;
                    $advanceCapRevisionNumber = (int) $currentRevision->revision_number;
                }
            }
            $advanceRevisionIds = DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('contract_id', $contractId)
                ->where('revision_number', '<=', $advanceCapRevisionNumber)
                ->whereIn('status', ['approved', 'superseded'])
                ->orderBy('revision_number')
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $advanceCap = $this->currencyPolicy->normalize(
                $this->percentOf($advanceCapAmount, $advanceCapPercent),
                $currencyPrecision,
                $roundingMode,
            );

            $alreadyRecovered = $advanceRevisionIds === [] ? '0.0000' : (string) DB::table('project_accounting_valuations as valuations')
                ->where('valuations.tenant_id', $tenant->getKey())
                ->where('valuations.workspace_id', $workspace->getKey())
                ->where('valuations.contract_id', $contractId)
                ->whereIn('valuations.contract_revision_id', $advanceRevisionIds)
                ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                ->where('valuations.idempotency_key', '<>', $key)
                ->when($correctionId !== null, fn ($query) => $query->where('valuations.id', '<>', $correctionId))
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_valuations as corrections')
                        ->where('corrections.tenant_id', $tenant->getKey())
                        ->where('corrections.workspace_id', $workspace->getKey())
                        ->whereColumn('corrections.correction_of_id', 'valuations.id')
                        ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                })
                ->sum('valuations.advance_recovery');
            $alreadyRecovered = $this->currencyPolicy->normalize(
                $alreadyRecovered,
                $currencyPrecision,
                $roundingMode,
            );
            $remainingAdvanceCap = Decimal::compare($advanceCap, $alreadyRecovered) > 0
                ? Decimal::subtract($advanceCap, $alreadyRecovered)
                : '0.0000';
            $suggestedAdvance = $this->currencyPolicy->normalize(
                $this->percentOf($gross, (string) $revision->advance_percent),
                $currencyPrecision,
                $roundingMode,
            );
            $requestedAdvanceInput = isset($data['advance_recovery'])
                ? $this->decimal($data['advance_recovery'], 'advance_recovery')
                : null;
            $requestedAdvance = $requestedAdvanceInput !== null
                ? $this->currencyPolicy->normalize($requestedAdvanceInput, $currencyPrecision, $roundingMode)
                : (Decimal::compare($suggestedAdvance, $remainingAdvanceCap) <= 0
                    ? $suggestedAdvance
                    : $remainingAdvanceCap);

            if ($requestedAdvanceInput !== null
                && Decimal::compare($requestedAdvanceInput, '0') > 0
                && Decimal::compare($requestedAdvance, '0') <= 0) {
                throw ValidationException::withMessages([
                    'advance_recovery' => 'مبلغ استهلاک پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }
            if (Decimal::compare($requestedAdvance, $remainingAdvanceCap) > 0) {
                throw ValidationException::withMessages([
                    'advance_recovery' => 'مبلغ استهلاک پیش‌پرداخت از مانده سقف تجمعی نسخه جاری قرارداد پس از کسر استهلاک‌های قبلی بیشتر است.',
                ]);
            }
            $advance = $requestedAdvance;
            $retentionInput = isset($data['retention_amount'])
                ? $this->decimal($data['retention_amount'], 'retention_amount')
                : null;
            $alreadyRetained = (string) DB::table('project_accounting_valuations as valuations')
                ->where('valuations.tenant_id', $tenant->getKey())
                ->where('valuations.workspace_id', $workspace->getKey())
                ->where('valuations.contract_id', $contractId)
                ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                ->whereNull('valuations.retention_released_at')
                ->where('valuations.idempotency_key', '<>', $key)
                ->when($correctionId !== null, fn ($query) => $query->where('valuations.id', '<>', $correctionId))
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_valuations as corrections')
                        ->where('corrections.tenant_id', $tenant->getKey())
                        ->where('corrections.workspace_id', $workspace->getKey())
                        ->whereColumn('corrections.correction_of_id', 'valuations.id')
                        ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                })
                ->sum('valuations.retention_amount');
            $alreadyRetained = $this->currencyPolicy->normalize(
                $alreadyRetained,
                $currencyPrecision,
                $roundingMode,
            );
            $retentionCapAmount = (string) $revision->contract_amount;
            $retentionCapPercent = (string) $revision->retention_percent;
            if ($correctionId !== null) {
                $currentRevision = DB::table('project_accounting_contract_revisions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_id', $contractId)
                    ->where('status', 'approved')
                    ->orderByDesc('revision_number')
                    ->first(['contract_amount', 'retention_percent']);

                if ($currentRevision) {
                    $retentionCapAmount = (string) $currentRevision->contract_amount;
                    $retentionCapPercent = (string) $currentRevision->retention_percent;
                }
            }
            $retentionCap = $this->currencyPolicy->normalize(
                $this->percentOf($retentionCapAmount, $retentionCapPercent),
                $currencyPrecision,
                $roundingMode,
            );
            $remainingRetentionCap = Decimal::compare($retentionCap, $alreadyRetained) > 0
                ? Decimal::subtract($retentionCap, $alreadyRetained)
                : '0.0000';
            $suggestedRetention = $this->currencyPolicy->normalize(
                $this->percentOf($gross, (string) $revision->retention_percent),
                $currencyPrecision,
                $roundingMode,
            );
            $retention = $retentionInput !== null
                ? $this->currencyPolicy->normalize($retentionInput, $currencyPrecision, $roundingMode)
                : (Decimal::compare($suggestedRetention, $remainingRetentionCap) <= 0
                    ? $suggestedRetention
                    : $remainingRetentionCap);

            if ($retentionInput !== null
                && Decimal::compare($retentionInput, '0') > 0
                && Decimal::compare($retention, '0') <= 0) {
                throw ValidationException::withMessages([
                    'retention_amount' => 'مبلغ سپرده پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }
            if (Decimal::compare($retention, $remainingRetentionCap) > 0) {
                throw ValidationException::withMessages([
                    'retention_amount' => 'مبلغ سپرده از مانده سقف تجمعی سپرده نسخه جاری قرارداد بیشتر است.',
                ]);
            }
            $deductionsTotal = Decimal::add(Decimal::add($advance, $retention), $deductions);
            if (Decimal::compare($deductionsTotal, $gross) > 0) {
                throw ValidationException::withMessages(['deductions_amount' => 'مجموع پیش‌پرداخت مستهلک‌شده، سپرده و کسورات از مبلغ ناخالص بیشتر است.']);
            }
            $net = Decimal::subtract($gross, $deductionsTotal);

            $hash = hash('sha256', json_encode([
                'project_id' => $projectId, 'contract_id' => $contractId,
                'revision_id' => $revisionId, 'type' => $type,
                'period_start' => $periodStart, 'period_end' => $periodEnd,
                'gross' => $gross, 'advance' => $advance, 'retention' => $retention,
                'deductions' => $deductions, 'net' => $net,
                'items' => $normalizedItems, 'correction_of_id' => $correctionId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای صورت‌وضعیت دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($correctionId !== null && DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('correction_of_id', $correctionId)
                ->exists()) {
                throw ValidationException::withMessages(['correction_of_id' => 'برای این صورت‌وضعیت قبلاً سند اصلاحی ثبت شده است.']);
            }

            foreach ($milestoneTotals as $milestoneId => $newAmount) {
                $milestone = DB::table('project_accounting_contract_milestones')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('contract_revision_id', $revisionId)
                    ->where('id', $milestoneId)
                    ->lockForUpdate()
                    ->first();

                if (! $milestone) {
                    throw ValidationException::withMessages([
                        'items' => 'مرحله پرداخت قرارداد دیگر در دسترس نیست؛ صفحه را تازه‌سازی کنید.',
                    ]);
                }

                $alreadyCommitted = (string) DB::table('project_accounting_valuation_items as items')
                    ->join('project_accounting_valuations as valuations', function ($join): void {
                        $join->on('valuations.id', '=', 'items.valuation_id')
                            ->on('valuations.tenant_id', '=', 'items.tenant_id')
                            ->on('valuations.workspace_id', '=', 'items.workspace_id');
                    })
                    ->where('items.tenant_id', $tenant->getKey())
                    ->where('items.workspace_id', $workspace->getKey())
                    ->where('items.contract_milestone_id', $milestoneId)
                    ->whereIn('valuations.status', ['draft', 'approved', 'partially_paid', 'settled'])
                    ->when($correctionId !== null, fn ($query) => $query->where('valuations.id', '<>', $correctionId))
                    ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                        $query->selectRaw('1')
                            ->from('project_accounting_valuations as corrections')
                            ->where('corrections.tenant_id', $tenant->getKey())
                            ->where('corrections.workspace_id', $workspace->getKey())
                            ->whereColumn('corrections.correction_of_id', 'valuations.id')
                            ->whereIn('corrections.status', ['draft', 'approved', 'partially_paid', 'settled']);
                    })
                    ->sum('items.amount');

                $nextCommitted = Decimal::add($alreadyCommitted, $newAmount);
                if (Decimal::compare($nextCommitted, (string) $milestone->amount) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'مجموع صورت‌وضعیت‌های این مرحله از سقف مبلغ مرحله پرداخت بیشتر می‌شود.',
                    ]);
                }
            }

            $count = (int) DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('contract_id', $contractId)
                ->lockForUpdate()
                ->count() + 1;
            $number = 'VAL-'.strtoupper(substr(hash('sha256', $projectId.':'.$contractId), 0, 6)).'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);

            $id = (int) DB::table('project_accounting_valuations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'contract_id' => $contractId,
                'contract_revision_id' => $revisionId,
                'correction_of_id' => $correctionId,
                'valuation_number' => $number,
                'valuation_type' => $type,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'currency' => strtoupper((string) $revision->currency),
                'gross_amount' => $gross,
                'advance_recovery' => $advance,
                'retention_amount' => $retention,
                'deductions_amount' => $deductions,
                'net_amount' => $net,
                'received_amount' => '0.0000',
                'due_on' => $dueOn,
                'journal_entry_id' => null,
                'status' => 'draft',
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_by' => $actor->getKey(),
                'approved_by' => null,
                'approved_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedItems as $item) {
                DB::table('project_accounting_valuation_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'valuation_id' => $id,
                    ...$item,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->projectEvent($tenant, $workspace, $actor, $projectId, 'valuation_created', $key, [
                'valuation_id' => $id,
                'valuation_number' => $number,
                'gross_amount' => $gross,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.valuation.created', $id, [
                'valuation_number' => $number,
                'valuation_type' => $type,
                'net_amount' => $net,
            ]);

            return $id;
        });
    }

    private function appendValuationJournalLines(array &$lines, int $chartAccountId, string $side, string $amount, ?int $costCenterId): void
    {
        if (Decimal::compare($amount, '0') <= 0) {
            return;
        }
        $lines[] = [
            'chart_account_id' => $chartAccountId,
            'cost_center_id' => $costCenterId,
            'side' => $side,
            'amount' => $amount,
        ];
    }

    public function cancelValuationDraft(int $workspaceId, int $valuationId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $valuationId, $actor): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $valuation = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->lockForUpdate()
                ->first();

            if (! $valuation) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $valuation->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            if ($valuation->status === 'cancelled') {
                return;
            }
            if ($valuation->status !== 'draft'
                || $valuation->journal_entry_id !== null
                || Decimal::compare((string) $valuation->received_amount, '0') > 0) {
                throw ValidationException::withMessages([
                    'valuation' => 'فقط پیش‌نویسِ ثبت‌نشده و تسویه‌نشده قابل لغو است.',
                ]);
            }

            $originalCorrectionId = $valuation->correction_of_id !== null
                ? (int) $valuation->correction_of_id
                : null;

            DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->update([
                    'status' => 'cancelled',
                    'cancelled_correction_of_id' => $originalCorrectionId,
                    'correction_of_id' => null,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'projects.valuation.draft_cancelled', $valuationId, [
                'correction_of_id' => $originalCorrectionId,
                'valuation_number' => (string) $valuation->valuation_number,
            ]);
        });
    }

    public function approveValuation(int $workspaceId, int $valuationId, User $actor): int
    {
        return DB::transaction(function () use ($workspaceId, $valuationId, $actor): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $valuation = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->lockForUpdate()
                ->first();

            if (! $valuation) {
                abort(404);
            }

            $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $valuation->project_id, true, $actor, (string) $membership->role, true);

            if (in_array($valuation->status, ['approved', 'partially_paid', 'settled'], true) && $valuation->journal_entry_id !== null) {
                return (int) $valuation->journal_entry_id;
            }
            if ($valuation->status !== 'draft') {
                throw ValidationException::withMessages(['valuation' => 'فقط صورت‌وضعیت پیش‌نویس قابل تأیید است.']);
            }
            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuation->contract_id)
                ->first();
            if (! $contract) {
                throw ValidationException::withMessages(['contract_id' => 'قرارداد صورت‌وضعیت یافت نشد.']);
            }

            // Corrections reverse the original posted journal instead of editing it.
            if ($valuation->correction_of_id !== null) {
                $original = DB::table('project_accounting_valuations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $valuation->correction_of_id)
                    ->where('status', 'approved')
                    ->lockForUpdate()
                    ->first();

                if (! $original || Decimal::compare((string) $original->received_amount, '0') > 0 || ! $original->journal_entry_id) {
                    throw ValidationException::withMessages(['correction_of_id' => 'صورت‌وضعیت اصلی قابل اصلاح نیست یا تسویه شده است.']);
                }

                $originalEntry = LedgerEntry::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereKey($original->journal_entry_id)
                    ->first();

                $existingReversal = LedgerEntry::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reversal_of_id', $originalEntry->getKey())
                    ->first();

                $reversal = $existingReversal
                    ?? $this->reversals->execute($workspace, $originalEntry, $actor, 'اصلاح صورت‌وضعیت '.$original->valuation_number);

                $originalAllocation = DB::table('project_accounting_ledger_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('ledger_entry_id', $originalEntry->getKey())
                    ->whereIn('allocation_type', ['income', 'expense'])
                    ->first();

                if ($originalAllocation) {
                    $this->createAllocation(
                        $tenant,
                        $workspace,
                        $actor,
                        (int) $valuation->project_id,
                        (int) $reversal->getKey(),
                        'reversal',
                        (string) $originalAllocation->allocated_amount,
                        (string) $originalAllocation->currency,
                        'project-reversal-'.substr(hash('sha256', (string) $originalAllocation->id), 0, 48),
                        (int) $originalAllocation->id,
                    );
                }
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);

            if (! $organization || strtoupper((string) $organization->currency) !== strtoupper((string) $valuation->currency)) {
                throw ValidationException::withMessages(['currency' => 'ثبت صورت‌وضعیت در دفترکل فقط با ارز مبنای سازمان انجام می‌شود.']);
            }

            $currencyPrecision = (int) ($organization->currency_precision ?? 2);
            $roundingMode = (string) ($organization->rounding_mode ?? 'half_up');
            $gross = $this->currencyPolicy->normalize((string) $valuation->gross_amount, $currencyPrecision, $roundingMode);
            $advance = $this->currencyPolicy->normalize((string) $valuation->advance_recovery, $currencyPrecision, $roundingMode);
            $retention = $this->currencyPolicy->normalize((string) $valuation->retention_amount, $currencyPrecision, $roundingMode);
            $deductions = $this->currencyPolicy->normalize((string) $valuation->deductions_amount, $currencyPrecision, $roundingMode);
            $deductionsTotal = Decimal::add(Decimal::add($advance, $retention), $deductions);
            if (Decimal::compare($deductionsTotal, $gross) > 0) {
                throw ValidationException::withMessages(['valuation' => 'کسورات صورت‌وضعیت پس از گردکردن از مبلغ ناخالص بیشتر می‌شود.']);
            }
            $net = Decimal::subtract($gross, $deductionsTotal);

            $this->chart->ensure($workspace, $actor);
            $chartId = fn (string $code): int => $this->chart->idForCode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $code,
            );

            $lines = [];
            $costCenterId = $project->cost_center_id !== null ? (int) $project->cost_center_id : null;
            if ($contract->contract_type === 'main') {
                $this->appendValuationJournalLines($lines, $chartId('1100'), 'debit', $net, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('2200'), 'debit', $advance, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('1300'), 'debit', $retention, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('6000'), 'debit', $deductions, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('4000'), 'credit', $gross, $costCenterId);
            } else {
                $this->appendValuationJournalLines($lines, $chartId('6000'), 'debit', $gross, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('2000'), 'credit', $net, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('1300'), 'credit', $advance, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('2100'), 'credit', $retention, $costCenterId);
                $this->appendValuationJournalLines($lines, $chartId('4100'), 'credit', $deductions, $costCenterId);
            }

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $valuation->currency,
                'description' => 'تأیید صورت‌وضعیت '.$valuation->valuation_number.' پروژه '.$project->code,
                'occurred_at' => now(),
                'source_type' => 'project_valuation',
                'source_id' => $valuationId,
                'idempotency_key' => 'project-valuation-post-'.substr(hash('sha256', (string) $valuation->idempotency_key), 0, 48),
                'branch_id' => $project->branch_id,
                'lines' => $lines,
            ]);

            DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->update([
                    'gross_amount' => $gross,
                    'advance_recovery' => $advance,
                    'retention_amount' => $retention,
                    'deductions_amount' => $deductions,
                    'net_amount' => $net,
                    'status' => 'approved',
                    'journal_entry_id' => $entryId,
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->createAllocation(
                $tenant,
                $workspace,
                $actor,
                (int) $valuation->project_id,
                $entryId,
                $contract->contract_type === 'main' ? 'income' : 'expense',
                $gross,
                (string) $valuation->currency,
                'valuation-allocation-'.substr(hash('sha256', (string) $valuation->idempotency_key), 0, 42),
            );

            $this->projectEvent($tenant, $workspace, $actor, (int) $valuation->project_id, 'valuation_approved', (string) $valuation->idempotency_key, [
                'valuation_id' => $valuationId,
                'ledger_entry_id' => $entryId,
                'gross_amount' => $gross,
            ]);
            $this->audit($tenant, $workspace, $actor, 'projects.valuation.approved', $valuationId, [
                'valuation_number' => (string) $valuation->valuation_number,
                'net_amount' => $net,
            ]);

            return $entryId;
        });
    }

    public function releaseValuationRetention(int $workspaceId, int $valuationId, User $actor, string $note): void
    {
        $normalizedNote = trim($note);
        if (mb_strlen($normalizedNote) < 5 || mb_strlen($normalizedNote) > 500) {
            throw ValidationException::withMessages([
                'release_note' => 'دلیل آزادسازی سپرده باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        DB::transaction(function () use ($workspaceId, $valuationId, $actor, $normalizedNote): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $valuation = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->lockForUpdate()
                ->first();

            if (! $valuation) {
                abort(404);
            }

            $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $valuation->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            if ($valuation->retention_released_at !== null) {
                return;
            }
            if (! in_array($valuation->status, ['approved', 'partially_paid'], true)
                || Decimal::compare((string) $valuation->retention_amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'valuation' => 'فقط سپرده مثبتِ صورت‌وضعیت تأییدشده قابل آزادسازی است.',
                ]);
            }
            if (Decimal::compare((string) $valuation->received_amount, (string) $valuation->net_amount) < 0) {
                throw ValidationException::withMessages([
                    'valuation' => 'آزادسازی سپرده پس از تسویه کامل مبلغ خالص صورت‌وضعیت مجاز است.',
                ]);
            }

            DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->update([
                    'retention_released_at' => now(),
                    'retention_released_by' => $actor->getKey(),
                    'retention_release_note' => $normalizedNote,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'projects.valuation.retention_released', $valuationId, [
                'valuation_number' => (string) $valuation->valuation_number,
                'retention_amount' => (string) $valuation->retention_amount,
                'currency' => (string) $valuation->currency,
                'release_note' => $normalizedNote,
            ]);
        });
    }

    public function recordValuationSettlement(int $workspaceId, int $valuationId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $valuationId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true, true);
            $key = $this->key($data['idempotency_key'] ?? null);
            $valuation = DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->lockForUpdate()
                ->first();

            if (! $valuation) {
                abort(404);
            }

            $contract = DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuation->contract_id)
                ->firstOrFail();

            $project = $this->project(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $valuation->project_id,
                true,
                $actor,
                (string) $membership->role,
                true,
            );

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);
            if (! $organization || strtoupper((string) $organization->currency) !== strtoupper((string) $valuation->currency)) {
                throw ValidationException::withMessages(['currency' => 'ارز تسویه باید با ارز مبنای سازمان یکسان باشد.']);
            }

            $amount = $this->currencyPolicy->normalize(
                $this->decimal($data['amount'] ?? null, 'amount', false),
                (int) ($organization->currency_precision ?? 2),
                (string) ($organization->rounding_mode ?? 'half_up'),
            );
            $financialAccountId = (int) ($data['financial_account_id'] ?? 0);
            $receivedAtWasProvided = filled($data['received_at'] ?? null);
            $receivedAt = $receivedAtWasProvided
                ? Carbon::parse((string) $data['received_at'])
                : now();
            // The server-generated timestamp is not part of the idempotency payload.
            $receivedAtPayload = $receivedAtWasProvided ? $receivedAt->toISOString() : null;
            $paymentNote = filled($data['note'] ?? null) ? trim((string) $data['note']) : null;
            if ($paymentNote !== null && mb_strlen($paymentNote) > 500) {
                throw ValidationException::withMessages([
                    'note' => 'یادداشت تسویه نباید بیش از ۵۰۰ نویسه باشد.',
                ]);
            }
            $hash = hash('sha256', json_encode([
                'valuation_id' => $valuationId,
                'financial_account_id' => $financialAccountId,
                'amount' => $amount,
                'currency' => $valuation->currency,
                'received_at' => $receivedAtPayload,
                'note' => $paymentNote ?? '',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('project_accounting_valuation_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای تسویه دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if (! in_array($valuation->status, ['approved', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['valuation' => 'فقط صورت‌وضعیت تأییدشده با مانده قابل تسویه است.']);
            }

            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.']);
            }
            if (DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('correction_of_id', $valuationId)
                ->exists()) {
                throw ValidationException::withMessages(['valuation' => 'صورت‌وضعیت اصلاح شده و دیگر قابل تسویه نیست.']);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $financialAccountId)
                ->where('is_active', true)
                ->first(['currency', 'branch_id']);

            if (! $account || strtoupper((string) $account->currency) !== strtoupper((string) $valuation->currency)) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی فعال و هم‌ارز صورت‌وضعیت انتخاب کنید.']);
            }
            if ($account->branch_id !== null && (int) $account->branch_id !== (int) $project->branch_id) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی باید متعلق به شعبه پروژه یا سطح سازمان باشد.']);
            }

            $totalDue = Decimal::add((string) $valuation->net_amount, (string) $valuation->retention_amount);
            $remaining = Decimal::subtract($totalDue, (string) $valuation->received_amount);
            if (Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ تسویه از مانده صورت‌وضعیت بیشتر است.']);
            }

            $this->chart->ensure($workspace, $actor);
            $cashChartId = $this->chart->idForFinancialAccount(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $financialAccountId,
            );
            $regularRemaining = Decimal::subtract(
                (string) $valuation->net_amount,
                Decimal::compare((string) $valuation->received_amount, (string) $valuation->net_amount) > 0
                    ? (string) $valuation->net_amount
                    : (string) $valuation->received_amount,
            );
            $regularPayment = Decimal::compare($amount, $regularRemaining) <= 0 ? $amount : $regularRemaining;
            $retentionPayment = Decimal::subtract($amount, $regularPayment);
            if (Decimal::compare($retentionPayment, '0') > 0 && $valuation->retention_released_at === null) {
                throw ValidationException::withMessages([
                    'amount' => 'پرداخت سپرده تا ثبت آزادسازی مجاز نیست؛ ابتدا آزادسازی سپرده را با دلیل ثبت کنید.',
                ]);
            }
            $lines = [];

            if ($contract->contract_type === 'main') {
                $this->appendValuationJournalLines($lines, $cashChartId, 'debit', $amount, null);
                $this->appendValuationJournalLines($lines, $this->chart->idForCode((int) $tenant->getKey(), (int) $workspace->getKey(), '1100'), 'credit', $regularPayment, null);
                $this->appendValuationJournalLines($lines, $this->chart->idForCode((int) $tenant->getKey(), (int) $workspace->getKey(), '1300'), 'credit', $retentionPayment, null);
            } else {
                $this->appendValuationJournalLines($lines, $this->chart->idForCode((int) $tenant->getKey(), (int) $workspace->getKey(), '2000'), 'debit', $regularPayment, null);
                $this->appendValuationJournalLines($lines, $this->chart->idForCode((int) $tenant->getKey(), (int) $workspace->getKey(), '2100'), 'debit', $retentionPayment, null);
                $this->appendValuationJournalLines($lines, $cashChartId, 'credit', $amount, null);
            }

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $valuation->currency,
                'description' => 'تسویه صورت‌وضعیت '.$valuation->valuation_number,
                'occurred_at' => $receivedAt,
                'source_type' => 'project_valuation_payment',
                'source_id' => $valuationId,
                'idempotency_key' => 'project-valuation-payment-'.substr(hash('sha256', $key), 0, 48),
                'branch_id' => $project->branch_id,
                'lines' => $lines,
            ]);

            $paymentId = (int) DB::table('project_accounting_valuation_payments')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'valuation_id' => $valuationId,
                'financial_account_id' => $financialAccountId,
                'ledger_entry_id' => $entryId,
                'amount' => $amount,
                'currency' => $valuation->currency,
                'note' => $paymentNote,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'received_by' => $actor->getKey(),
                'received_at' => $receivedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newReceived = Decimal::add((string) $valuation->received_amount, $amount);
            $status = Decimal::compare($newReceived, $totalDue) >= 0 ? 'settled' : 'partially_paid';

            DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $valuationId)
                ->update(['received_amount' => $newReceived, 'status' => $status, 'updated_at' => now()]);

            $this->audit($tenant, $workspace, $actor, 'projects.valuation.payment_recorded', $paymentId, [
                'valuation_id' => $valuationId,
                'amount' => $amount,
                'currency' => (string) $valuation->currency,
            ]);

            return $paymentId;
        });
    }

    public function attachDocument(int $workspaceId, int $projectId, User $actor, UploadedFile $file, string $idempotencyKey, ?int $progressReportId = null): int
    {
        $storedPath = null;
        $reservationId = null;

        try {
            return DB::transaction(function () use ($workspaceId, $projectId, $actor, $file, $idempotencyKey, $progressReportId, &$storedPath, &$reservationId): int {
                [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
                $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, true, $actor, (string) $membership->role, true);

                $fileSize = $file->getSize();
                if (! $file->isValid()
                    || ! is_int($fileSize)
                    || $fileSize < 1
                    || $fileSize > 20 * 1024 * 1024) {
                    throw ValidationException::withMessages(['file' => 'فایل باید معتبر، غیرخالی و حداکثر ۲۰ مگابایت باشد.']);
                }

                $allowedMimes = [
                    'application/pdf',
                    'image/jpeg',
                    'image/png',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ];
                $mime = (string) $file->getMimeType();
                if (! in_array($mime, $allowedMimes, true)) {
                    throw ValidationException::withMessages(['file' => 'فقط PDF، تصویر JPG/PNG و فایل DOCX/XLSX مجاز است.']);
                }

                $key = $this->key($idempotencyKey);
                $temporaryPath = $file->getRealPath();
                if (! is_string($temporaryPath) || ! is_file($temporaryPath) || ! is_readable($temporaryPath)) {
                    throw ValidationException::withMessages(['file' => 'مسیر موقت فایل بارگذاری‌شده قابل خواندن نیست.']);
                }

                $fileHash = hash_file('sha256', $temporaryPath);
                if (! is_string($fileHash) || $fileHash === '') {
                    throw ValidationException::withMessages(['file' => 'محاسبه اثرانگشت فایل ناموفق بود.']);
                }
                $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName) ?: 'document';
                $originalName = mb_substr($originalName, 0, 255);
                $payloadHash = hash('sha256', json_encode([
                    'project_id' => $projectId,
                    'progress_report_id' => $progressReportId,
                    'sha256' => $fileHash,
                    'mime_type' => $mime,
                    'original_name' => $originalName,
                    'size_bytes' => (int) $file->getSize(),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                $existing = DB::table('project_accounting_documents')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای مدرک متفاوتی استفاده شده است.']);
                    }

                    return (int) $existing->id;
                }

                if ($progressReportId !== null && ! DB::table('project_accounting_progress_reports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('id', $progressReportId)
                    ->exists()) {
                    throw ValidationException::withMessages(['progress_report_id' => 'گزارش پیشرفت متعلق به همین پروژه نیست.']);
                }

                $this->uploadQuota->assertCanStore($fileSize);

                $directory = 'tenants/'.$tenant->getKey().'/workspaces/'.$workspace->getKey().'/projects/'.$projectId;
                $extension = strtolower((string) ($file->guessExtension() ?: 'bin'));
                $filename = Str::uuid()->toString().'.'.$extension;
                $storedPath = $directory.'/'.$filename;
                $reservationId = $this->tenantStorageQuota->reserve(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'local',
                    $storedPath,
                    $fileSize,
                );
                $writtenPath = Storage::disk('local')->putFileAs($directory, $file, $filename);

                if (! is_string($writtenPath) || $writtenPath !== $storedPath) {
                    throw ValidationException::withMessages(['file' => 'ذخیره امن فایل ناموفق بود.']);
                }

                // Read back the persisted private object and derive integrity metadata
                // from those bytes, not only from the upload's temporary source.
                $storedContents = Storage::disk('local')->get($storedPath);
                if (! is_string($storedContents)) {
                    throw ValidationException::withMessages(['file' => 'خواندن فایل ذخیره‌شده برای بررسی صحت ناموفق بود.']);
                }

                $storedSize = strlen($storedContents);
                $storedHash = hash('sha256', $storedContents);
                unset($storedContents);

                if ($storedSize < 1
                    || $storedSize > 20 * 1024 * 1024
                    || ! hash_equals($fileHash, $storedHash)
                    || $storedSize !== $fileSize) {
                    throw ValidationException::withMessages(['file' => 'بایت‌های فایل ذخیره‌شده با فایل بارگذاری‌شده مطابقت ندارند.']);
                }

                $id = (int) DB::table('project_accounting_documents')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'project_id' => $projectId,
                    'progress_report_id' => $progressReportId,
                    'disk' => 'local',
                    'path' => $storedPath,
                    'original_name' => $originalName,
                    'mime_type' => $mime,
                    'size_bytes' => $storedSize,
                    'sha256' => $storedHash,
                    'idempotency_key' => $key,
                    'payload_hash' => $payloadHash,
                    'uploaded_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->tenantStorageQuota->commitReservation(
                    $reservationId,
                    'project_accounting_document',
                    $id,
                    $storedSize,
                );

                $this->audit($tenant, $workspace, $actor, 'projects.document.uploaded', $id, [
                    'mime_type' => $mime,
                    'size_bytes' => $storedSize,
                ]);

                return $id;
            });
        } catch (\Throwable $exception) {
            if ($reservationId !== null) {
                $this->tenantStorageQuota->releaseReservation($reservationId);
            }

            if (is_string($storedPath) && $storedPath !== '') {
                try {
                    Storage::disk('local')->delete($storedPath);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }

    public function document(int $workspaceId, int $documentId, User $actor): array
    {
        return $this->resolvePrivateDocument($workspaceId, $documentId, $actor, false);
    }

    /**
     * Return the exact private byte stream whose SHA-256 digest was verified.
     *
     * @return array<string, mixed>
     */
    public function documentDownload(int $workspaceId, int $documentId, User $actor): array
    {
        return $this->resolvePrivateDocument($workspaceId, $documentId, $actor, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePrivateDocument(
        int $workspaceId,
        int $documentId,
        User $actor,
        bool $keepVerifiedStream,
    ): array {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $document = DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $documentId)
            ->first();

        if (! $document) {
            abort(404);
        }

        $this->project(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $document->project_id,
            false,
            $actor,
            (string) $membership->role,
        );

        $extensionPattern = match ((string) $document->mime_type) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpe?g',
            'image/png' => 'png',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            default => null,
        };
        $pathPattern = '#^tenants/'.(int) $tenant->getKey().'/workspaces/'.(int) $workspace->getKey()
            .'/projects/'.(int) $document->project_id.'/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\\.'.$extensionPattern.'$#iD';

        if ((string) $document->disk !== 'local'
            || $extensionPattern === null
            || ! is_string($document->path)
            || preg_match($pathPattern, $document->path) !== 1
            || ! is_string($document->sha256)
            || preg_match('/^[a-f0-9]{64}$/i', $document->sha256) !== 1
            || ! is_numeric($document->size_bytes)
            || (int) $document->size_bytes < 0
            || (int) $document->size_bytes > 20 * 1024 * 1024) {
            abort(404);
        }

        $source = Storage::disk('local')->readStream((string) $document->path);
        if (! is_resource($source)) {
            $this->audit($tenant, $workspace, $actor, 'projects.document.integrity_failed', $documentId, [
                'reason' => 'file_missing_or_unreadable',
            ]);
            abort(404);
        }

        // Copy the source into a private temporary stream while hashing the exact
        // bytes. The controller later sends this same verified snapshot, not a
        // second disk read that could race with file replacement or modification.
        $verified = fopen('php://temp/maxmemory:5242880', 'w+b');
        if (! is_resource($verified)) {
            fclose($source);
            $this->audit($tenant, $workspace, $actor, 'projects.document.integrity_failed', $documentId, [
                'reason' => 'verification_buffer_unavailable',
            ]);
            abort(404);
        }

        $hashContext = hash_init('sha256');
        $bytesCopied = 0;
        $copyFailed = false;

        try {
            while (! feof($source)) {
                $chunk = fread($source, 1024 * 1024);
                if ($chunk === false) {
                    $copyFailed = true;
                    break;
                }
                if ($chunk === '') {
                    if (! feof($source)) {
                        $copyFailed = true;
                    }
                    break;
                }

                hash_update($hashContext, $chunk);
                $chunkLength = strlen($chunk);
                $offset = 0;
                while ($offset < $chunkLength) {
                    $written = fwrite($verified, substr($chunk, $offset));
                    if ($written === false || $written === 0) {
                        $copyFailed = true;
                        break 2;
                    }

                    $offset += $written;
                    $bytesCopied += $written;
                }
            }
        } finally {
            fclose($source);
        }

        $actualHash = hash_final($hashContext);
        $expectedSize = (int) $document->size_bytes;
        $sizeMatches = $bytesCopied === $expectedSize;
        $hashMatches = hash_equals(strtolower((string) $document->sha256), strtolower($actualHash));

        if ($copyFailed || ! $sizeMatches || ! $hashMatches || ! rewind($verified)) {
            fclose($verified);
            $reason = $copyFailed
                ? 'file_read_failed'
                : (! $hashMatches ? 'sha256_mismatch' : 'size_mismatch');

            $this->audit($tenant, $workspace, $actor, 'projects.document.integrity_failed', $documentId, [
                'reason' => $reason,
            ]);
            abort(404);
        }

        $result = (array) $document;
        if ($keepVerifiedStream) {
            $result['verified_stream'] = $verified;
        } else {
            fclose($verified);
        }

        return $result;
    }

    private function plannedPhysicalProgressForDate($stages, string $date): ?string
    {
        if ($stages->isEmpty()) {
            return null;
        }

        $plannedProgress = '0.0000';
        foreach ($stages as $stage) {
            if (! $stage->planned_start_on || ! $stage->planned_finish_on) {
                return null;
            }

            $start = (string) $stage->planned_start_on;
            $finish = (string) $stage->planned_finish_on;
            if ($finish < $start) {
                return null;
            }

            if ($date < $start) {
                $stageProgress = '0.0000';
            } elseif ($date >= $finish) {
                $stageProgress = '100.0000';
            } else {
                $totalDays = (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($finish))->days;
                $elapsedDays = (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($date))->days;
                $stageProgress = $totalDays === 0
                    ? '100.0000'
                    : Decimal::divide(Decimal::multiply((string) $elapsedDays, '100.0000'), (string) $totalDays);
            }

            $weighted = Decimal::divide(
                Decimal::multiply((string) $stage->weight_percent, $stageProgress),
                '100.0000',
            );
            $plannedProgress = Decimal::add($plannedProgress, $weighted);
        }

        return $plannedProgress;
    }

    public function dashboard(int $workspaceId, int $projectId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $project = $this->project((int) $tenant->getKey(), (int) $workspace->getKey(), $projectId, false, $actor, (string) $membership->role);

        $latestProgress = DB::table('project_accounting_progress_reports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'approved')
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->first();

        $isDelayed = $project->ends_on !== null
            && $project->ends_on < today()->toDateString()
            && $project->status !== 'completed';

        $canManage = $this->permissions->allows($membership->role, 'projects.manage', (int) $workspace->getKey())
            && $this->canManageBranch(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $project->branch_id !== null ? (int) $project->branch_id : null,
            );
        $canManageFinance = $canManage && $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey());
        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', (int) $workspace->getKey());
        $visibleProject = clone $project;
        if (! $canViewFinance) {
            $visibleProject->budget_amount = null;
        }

        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $partyIds = collect([$project->client_party_id, $project->contractor_party_id])
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->merge(DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->whereNotNull('counterparty_party_id')
                ->pluck('counterparty_party_id')
                ->map(static fn ($id): int => (int) $id))
            ->unique()
            ->values()
            ->all();
        $partiesQuery = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active');
        if (! $canViewAllBranches) {
            // A Branch-scoped member only sees partners already attached to this authorized project.
            if ($partyIds === []) {
                $partiesQuery->whereRaw('1 = 0');
            } else {
                $partiesQuery->whereIn('id', $partyIds);
            }
        }
        $parties = $partiesQuery->orderBy('name')->get(['id', 'name', 'type']);

        $financialAccounts = $canManageFinance
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('currency', $project->currency)
                ->where(function ($query) use ($project): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $project->branch_id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'branch_id'])
            : collect();

        $financialCategories = $canManageFinance
            ? DB::table('financial_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type'])
            : collect();

        $contracts = $canViewFinance
            ? DB::table('project_accounting_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->orderByDesc('id')
                ->get()
            : collect();

        $contractIds = $contracts->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $contractRevisions = $canViewFinance && $contractIds !== []
            ? DB::table('project_accounting_contract_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('contract_id', $contractIds)
                ->orderByDesc('revision_number')
                ->get()
            : collect();

        $contractRevisionIds = $contractRevisions->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $contractGuarantees = $contractRevisionIds === [] ? collect() : DB::table('project_accounting_contract_guarantees as guarantees')
            ->leftJoin('project_accounting_documents as documents', function ($join): void {
                $join->on('documents.id', '=', 'guarantees.document_id')
                    ->on('documents.tenant_id', '=', 'guarantees.tenant_id')
                    ->on('documents.workspace_id', '=', 'guarantees.workspace_id');
            })
            ->leftJoin('project_accounting_contract_milestones as milestones', function ($join): void {
                $join->on('milestones.id', '=', 'guarantees.contract_milestone_id')
                    ->on('milestones.tenant_id', '=', 'guarantees.tenant_id')
                    ->on('milestones.workspace_id', '=', 'guarantees.workspace_id')
                    ->on('milestones.contract_revision_id', '=', 'guarantees.contract_revision_id');
            })
            ->where('guarantees.tenant_id', $tenant->getKey())
            ->where('guarantees.workspace_id', $workspace->getKey())
            ->whereIn('guarantees.contract_revision_id', $contractRevisionIds)
            ->orderByDesc('guarantees.issued_on')
            ->orderByDesc('guarantees.id')
            ->get([
                'guarantees.*',
                'documents.original_name as document_name',
                'milestones.sequence as contract_milestone_sequence',
                'milestones.title as contract_milestone_title',
            ])
            ->map(static function (object $guarantee): object {
                $guarantee->display_status = $guarantee->status === 'active'
                    && $guarantee->expires_on < today()->toDateString()
                    ? 'expired'
                    : $guarantee->status;

                return $guarantee;
            });
        $contractMilestones = $contractRevisionIds === [] ? collect() : DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('contract_revision_id', $contractRevisionIds)
            ->orderBy('sequence')
            ->get();

        $contractMilestoneIds = $contractMilestones->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $milestoneInvoiceItems = $contractMilestoneIds === [] ? collect() : DB::table('project_accounting_valuation_items as items')
            ->join('project_accounting_valuations as valuations', function ($join): void {
                $join->on('valuations.id', '=', 'items.valuation_id')
                    ->on('valuations.tenant_id', '=', 'items.tenant_id')
                    ->on('valuations.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->whereIn('items.contract_milestone_id', $contractMilestoneIds)
            ->whereIn('valuations.status', ['approved', 'partially_paid', 'settled'])
            ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                $query->selectRaw('1')
                    ->from('project_accounting_valuations as corrections')
                    ->where('corrections.tenant_id', $tenant->getKey())
                    ->where('corrections.workspace_id', $workspace->getKey())
                    ->whereColumn('corrections.correction_of_id', 'valuations.id')
                    ->whereIn('corrections.status', ['approved', 'partially_paid', 'settled']);
            })
            ->get([
                'items.contract_milestone_id',
                'items.amount as line_amount',
                'valuations.gross_amount',
                'valuations.advance_recovery',
                'valuations.received_amount',
            ]);

        $milestoneTotals = [];
        foreach ($milestoneInvoiceItems as $invoiceItem) {
            $milestoneId = (int) $invoiceItem->contract_milestone_id;
            $milestoneTotals[$milestoneId] ??= ['invoiced' => '0.0000', 'paid' => '0.0000'];
            $milestoneTotals[$milestoneId]['invoiced'] = Decimal::add(
                $milestoneTotals[$milestoneId]['invoiced'],
                (string) $invoiceItem->line_amount,
            );

            if (Decimal::compare((string) $invoiceItem->gross_amount, '0') > 0) {
                // Recovered advances were collected before this valuation and count toward
                // the milestone's paid amount alongside receipts posted after approval.
                $creditedAmount = Decimal::add(
                    (string) $invoiceItem->received_amount,
                    (string) $invoiceItem->advance_recovery,
                );

                if (Decimal::compare($creditedAmount, '0') > 0) {
                    $receivedRatio = Decimal::divide(
                        $creditedAmount,
                        (string) $invoiceItem->gross_amount,
                    );
                    $linePaid = Decimal::multiply((string) $invoiceItem->line_amount, $receivedRatio);
                    $milestoneTotals[$milestoneId]['paid'] = Decimal::add(
                        $milestoneTotals[$milestoneId]['paid'],
                        $linePaid,
                    );
                }
            }
        }

        $contractMilestones = $contractMilestones->map(function (object $milestone) use ($milestoneTotals): object {
            $totals = $milestoneTotals[(int) $milestone->id] ?? ['invoiced' => '0.0000', 'paid' => '0.0000'];
            $invoiced = $totals['invoiced'];
            $paid = $totals['paid'];
            $remainingToInvoice = Decimal::subtract((string) $milestone->amount, $invoiced);
            $remainingToReceive = Decimal::subtract($invoiced, $paid);
            $balance = Decimal::subtract((string) $milestone->amount, $paid);

            if (Decimal::compare($remainingToInvoice, '0') < 0) {
                $remainingToInvoice = '0.0000';
            }
            if (Decimal::compare($remainingToReceive, '0') < 0) {
                $remainingToReceive = '0.0000';
            }
            if (Decimal::compare($balance, '0') < 0) {
                $balance = '0.0000';
            }

            $status = 'scheduled';
            if (Decimal::compare($paid, (string) $milestone->amount) >= 0) {
                $status = 'paid';
            } elseif ($milestone->planned_on !== null
                && $milestone->planned_on < today()->toDateString()
                && Decimal::compare($balance, '0') > 0) {
                $status = 'overdue';
            } elseif (Decimal::compare($paid, '0') > 0) {
                $status = 'partially_paid';
            } elseif (Decimal::compare($invoiced, '0') > 0) {
                $status = 'invoiced';
            }

            $milestone->invoiced_amount = $invoiced;
            $milestone->paid_amount = $paid;
            $milestone->remaining_to_invoice = $remainingToInvoice;
            $milestone->remaining_to_receive = $remainingToReceive;
            $milestone->balance_amount = $balance;
            $milestone->status = $status;

            return $milestone;
        });

        $documents = DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->orderByDesc('created_at')
            ->get(['id', 'original_name', 'mime_type', 'size_bytes', 'created_at', 'progress_report_id']);

        $dailyLogs = DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $ledgerEntries = $canManageFinance
            ? DB::table('ledger_entries as entries')
                ->leftJoinSub(
                    DB::table('project_accounting_ledger_allocations')
                        ->select('ledger_entry_id')
                        ->selectRaw("SUM(CASE WHEN allocation_type = 'reversal' THEN -allocated_amount ELSE allocated_amount END) as allocated_amount")
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->groupBy('ledger_entry_id'),
                    'allocations',
                    'allocations.ledger_entry_id',
                    '=',
                    'entries.id',
                )
                ->where('entries.tenant_id', $tenant->getKey())
                ->where('entries.workspace_id', $workspace->getKey())
                ->whereIn('entries.type', ['income', 'expense', 'journal'])
                ->where('entries.currency', $project->currency)
                ->whereRaw('entries.amount > COALESCE(allocations.allocated_amount, 0)')
                ->where(function ($query) use ($project): void {
                    $query->whereNull('entries.branch_id')->orWhere('entries.branch_id', $project->branch_id);
                })
                ->orderByDesc('entries.occurred_at')
                ->limit(100)
                ->get([
                    'entries.id', 'entries.type', 'entries.amount', 'entries.currency',
                    'entries.description', 'entries.occurred_at', 'entries.branch_id',
                    DB::raw('COALESCE(allocations.allocated_amount, 0) as allocated_amount'),
                ])
            : collect();

        $allocations = DB::table('project_accounting_ledger_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->get(['id', 'allocation_type', 'allocated_amount', 'reverses_allocation_id']);

        $income = '0.0000';
        $expenses = '0.0000';
        $reversedIncome = '0.0000';
        $reversedExpenses = '0.0000';

        foreach ($allocations as $allocation) {
            if ($allocation->allocation_type === 'income') {
                $income = Decimal::add($income, (string) $allocation->allocated_amount);
            } elseif ($allocation->allocation_type === 'expense') {
                $expenses = Decimal::add($expenses, (string) $allocation->allocated_amount);
            } elseif ($allocation->allocation_type === 'reversal' && $allocation->reverses_allocation_id !== null) {
                $original = $allocations->firstWhere('id', $allocation->reverses_allocation_id);
                if ($original && $original->allocation_type === 'income') {
                    $reversedIncome = Decimal::add($reversedIncome, (string) $allocation->allocated_amount);
                } elseif ($original && $original->allocation_type === 'expense') {
                    $reversedExpenses = Decimal::add($reversedExpenses, (string) $allocation->allocated_amount);
                }
            }
        }

        $netIncome = Decimal::subtract($income, $reversedIncome);
        $netExpenses = Decimal::subtract($expenses, $reversedExpenses);

        $wbsRevisions = DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->orderByDesc('revision_number')
            ->get([
                'id', 'revision_number', 'based_on_revision_id', 'status',
                'change_reason', 'created_at', 'approved_at',
            ]);
        $approvedWbsRevision = $wbsRevisions->firstWhere('status', 'approved');
        $draftWbsRevision = $wbsRevisions->firstWhere('status', 'draft');
        $workingWbsRevision = $draftWbsRevision ?? $approvedWbsRevision;
        $wbsStageChanges = DB::table('project_accounting_wbs_stage_changes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static function (object $change) use ($canViewFinance): object {
                $change->previous_values = json_decode((string) $change->previous_values, true, 512, JSON_THROW_ON_ERROR);
                $change->new_values = json_decode((string) $change->new_values, true, 512, JSON_THROW_ON_ERROR);

                if (! $canViewFinance) {
                    unset($change->previous_values['budget_amount'], $change->new_values['budget_amount']);
                }

                return $change;
            });

        $wbsStages = $workingWbsRevision
            ? DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->where('wbs_revision_id', $workingWbsRevision->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get([
                    'id', 'project_id', 'wbs_revision_id', 'parent_stage_id', 'code', 'title', 'weight_percent',
                    DB::raw($canViewFinance ? 'budget_amount' : 'NULL as budget_amount'),
                    'planned_start_on', 'planned_finish_on', 'sort_order', 'status', 'approved_by', 'approved_at',
                ])
            : collect();

        $stageAssignees = $this->stageAssigneeCandidates(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $project->branch_id !== null ? (int) $project->branch_id : null,
        );
        $stageIds = $wbsStages->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $assigneesById = collect($stageAssignees)->keyBy('id');
        $assignmentsByStage = collect();

        if ($stageIds !== [] && $assigneesById->isNotEmpty()) {
            $assignmentsByStage = DB::table('project_accounting_stage_assignments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('project_id', $projectId)
                ->whereIn('stage_id', $stageIds)
                ->whereIn('assignee_user_id', $assigneesById->keys()->all())
                ->get(['stage_id', 'assignee_user_id'])
                ->keyBy('stage_id');
        }

        foreach ($wbsStages as $stage) {
            $assignment = $assignmentsByStage->get((int) $stage->id);
            $assignee = $assignment === null
                ? null
                : $assigneesById->get((int) $assignment->assignee_user_id);
            $stage->assignee_user_id = $assignee['id'] ?? null;
            $stage->assignee_name = $assignee['name'] ?? null;
        }

        $progressTrend = DB::table('project_accounting_progress_reports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'approved')
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->limit(24)
            ->get([
                'id', 'report_number', 'period_start', 'period_end', 'wbs_revision_id',
                'weighted_physical_progress',
                DB::raw($canViewFinance ? 'weighted_financial_progress' : 'NULL as weighted_financial_progress'),
            ])
            ->reverse()
            ->values();

        foreach ($progressTrend as $point) {
            if ($point->weighted_physical_progress !== null) {
                $point->weighted_physical_progress = Decimal::add('0.0000', (string) $point->weighted_physical_progress);
            }

            if ($point->weighted_financial_progress !== null) {
                $point->weighted_financial_progress = Decimal::add('0.0000', (string) $point->weighted_financial_progress);
            }

            $scheduledStages = DB::table('project_accounting_stages as stages')
                ->where('stages.tenant_id', $tenant->getKey())
                ->where('stages.workspace_id', $workspace->getKey())
                ->where('stages.project_id', $projectId)
                ->where('stages.wbs_revision_id', $point->wbs_revision_id ?? 0)
                ->whereIn('stages.status', ['approved', 'superseded'])
                ->whereNotExists(function ($query) use ($point): void {
                    $query->selectRaw('1')
                        ->from('project_accounting_stages as children')
                        ->whereColumn('children.parent_stage_id', 'stages.id')
                        ->whereColumn('children.tenant_id', 'stages.tenant_id')
                        ->whereColumn('children.workspace_id', 'stages.workspace_id')
                        ->where('children.wbs_revision_id', $point->wbs_revision_id ?? 0)
                        ->whereIn('children.status', ['approved', 'superseded']);
                })
                ->orderBy('stages.id')
                ->get(['stages.weight_percent', 'stages.planned_start_on', 'stages.planned_finish_on']);

            $planned = $this->plannedPhysicalProgressForDate($scheduledStages, (string) $point->period_end);
            $point->planned_physical_progress = $planned;
            $point->physical_schedule_variance = $planned === null
                ? null
                : Decimal::add((string) $point->weighted_physical_progress, '-'.$planned);
        }

        $progressReports = DB::table('project_accounting_progress_reports as reports')
            ->leftJoin('project_accounting_progress_reports as original_reports', function ($join): void {
                $join->on('original_reports.id', '=', 'reports.correction_of_id')
                    ->on('original_reports.tenant_id', '=', 'reports.tenant_id')
                    ->on('original_reports.workspace_id', '=', 'reports.workspace_id')
                    ->on('original_reports.project_id', '=', 'reports.project_id');
            })
            ->leftJoin('users as submitters', 'submitters.id', '=', 'reports.submitted_by')
            ->leftJoin('users as approvers', 'approvers.id', '=', 'reports.approved_by')
            ->leftJoin('users as rejectors', 'rejectors.id', '=', 'reports.rejected_by')
            ->where('reports.tenant_id', $tenant->getKey())
            ->where('reports.workspace_id', $workspace->getKey())
            ->where('reports.project_id', $projectId)
            ->orderByDesc('reports.period_end')
            ->get([
                'reports.id', 'reports.project_id', 'reports.correction_of_id', 'reports.wbs_revision_id', 'reports.report_number',
                'reports.period_start', 'reports.period_end', 'reports.summary', 'reports.status',
                'original_reports.report_number as correction_of_report_number',
                'reports.weighted_physical_progress',
                DB::raw($canViewFinance ? 'reports.weighted_financial_progress' : 'NULL as weighted_financial_progress'),
                'reports.submitted_by', 'reports.approved_by', 'reports.rejected_by',
                'reports.submitted_at', 'reports.approved_at', 'reports.rejected_at', 'reports.rejection_reason',
                'submitters.name as submitted_by_name',
                'approvers.name as approved_by_name',
                'rejectors.name as rejected_by_name',
            ]);
        $progressReportIds = $progressReports->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $progressReportItems = $progressReportIds === [] ? collect() : DB::table('project_accounting_progress_items as items')
            ->join('project_accounting_progress_reports as reports', function ($join): void {
                $join->on('reports.id', '=', 'items.progress_report_id')
                    ->on('reports.tenant_id', '=', 'items.tenant_id')
                    ->on('reports.workspace_id', '=', 'items.workspace_id')
                    ->on('reports.project_id', '=', 'items.project_id')
                    ->on('reports.wbs_revision_id', '=', 'items.wbs_revision_id');
            })
            ->join('project_accounting_stages as stages', function ($join): void {
                $join->on('stages.id', '=', 'items.stage_id')
                    ->on('stages.tenant_id', '=', 'items.tenant_id')
                    ->on('stages.workspace_id', '=', 'items.workspace_id')
                    ->on('stages.project_id', '=', 'items.project_id')
                    ->on('stages.wbs_revision_id', '=', 'items.wbs_revision_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->whereIn('items.progress_report_id', $progressReportIds)
            ->orderBy('stages.sort_order')
            ->orderBy('stages.id')
            ->get([
                'items.progress_report_id',
                'items.stage_id',
                'stages.code as stage_code',
                'stages.title as stage_title',
                'items.physical_progress_percent',
                DB::raw($canViewFinance ? 'items.financial_progress_percent' : 'NULL as financial_progress_percent'),
                'items.notes',
            ])
            ->groupBy('progress_report_id');
        $progressReports = $progressReports->map(function (object $report) use ($progressReportItems): object {
            $report->items = ($progressReportItems[(int) $report->id] ?? collect())->values();

            return $report;
        });

        $valuations = $canViewFinance
            ? DB::table('project_accounting_valuations as valuations')
                ->leftJoin('project_accounting_valuations as source_valuations', function ($join): void {
                    $join->on('source_valuations.id', '=', 'valuations.correction_of_id')
                        ->on('source_valuations.tenant_id', '=', 'valuations.tenant_id')
                        ->on('source_valuations.workspace_id', '=', 'valuations.workspace_id');
                })
                ->where('valuations.tenant_id', $tenant->getKey())
                ->where('valuations.workspace_id', $workspace->getKey())
                ->where('valuations.project_id', $projectId)
                ->orderByDesc('valuations.id')
                ->get([
                    'valuations.*',
                    'source_valuations.valuation_number as correction_of_valuation_number',
                    DB::raw('EXISTS (SELECT 1 FROM project_accounting_valuations as corrections WHERE corrections.tenant_id = valuations.tenant_id AND corrections.workspace_id = valuations.workspace_id AND corrections.correction_of_id = valuations.id) as has_active_correction'),
                ])
            : collect();
        $valuations = $valuations->map(static function (object $valuation): object {
            $valuation->has_active_correction = (bool) $valuation->has_active_correction;
            $canBeSettled = ! $valuation->has_active_correction
                && in_array($valuation->status, ['approved', 'partially_paid'], true);
            $payableTotal = Decimal::add(
                (string) $valuation->net_amount,
                $valuation->retention_released_at !== null
                    ? (string) $valuation->retention_amount
                    : '0.0000',
            );
            $remaining = Decimal::subtract($payableTotal, (string) $valuation->received_amount);
            $valuation->remaining_payable_amount = $canBeSettled
                && Decimal::compare($remaining, '0') > 0
                    ? $remaining
                    : '0.0000';
            $valuation->can_release_retention = ! $valuation->has_active_correction
                && $valuation->retention_released_at === null
                && Decimal::compare((string) $valuation->retention_amount, '0') > 0
                && Decimal::compare((string) $valuation->received_amount, (string) $valuation->net_amount) >= 0
                && in_array($valuation->status, ['approved', 'partially_paid'], true);

            return $valuation;
        });

        $valuationPayments = $canViewFinance
            ? DB::table('project_accounting_valuation_payments as payments')
                ->join('project_accounting_valuations as valuations', function ($join): void {
                    $join->on('valuations.id', '=', 'payments.valuation_id')
                        ->on('valuations.tenant_id', '=', 'payments.tenant_id')
                        ->on('valuations.workspace_id', '=', 'payments.workspace_id');
                })
                ->join('financial_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'payments.financial_account_id')
                        ->on('accounts.tenant_id', '=', 'payments.tenant_id')
                        ->on('accounts.workspace_id', '=', 'payments.workspace_id');
                })
                ->where('payments.tenant_id', $tenant->getKey())
                ->where('payments.workspace_id', $workspace->getKey())
                ->where('valuations.project_id', $projectId)
                ->orderByDesc('payments.received_at')
                ->orderByDesc('payments.id')
                ->get([
                    'payments.id',
                    'payments.valuation_id',
                    'valuations.valuation_number',
                    'payments.amount',
                    'payments.currency',
                    'payments.received_at',
                    'payments.note',
                    'accounts.name as financial_account_name',
                    'payments.ledger_entry_id',
                ])
            : [];

        return [
            'project' => $visibleProject,
            'progressTrend' => $progressTrend,
            'progress' => $latestProgress ? [
                'physical' => Decimal::add('0.0000', (string) $latestProgress->weighted_physical_progress),
                'financial' => $canViewFinance
                    ? Decimal::add('0.0000', (string) $latestProgress->weighted_financial_progress)
                    : null,
                'period_end' => $latestProgress->period_end,
            ] : null,
            'schedule' => [
                'is_delayed' => $isDelayed,
                'planned_end' => $project->ends_on,
            ],
            'canManage' => $canManage,
            'canManageFinance' => $canManageFinance,
            'canViewFinance' => $canViewFinance,
            'canViewPartnerDirectory' => $canViewAllBranches,
            'parties' => $parties,
            'financialAccounts' => $financialAccounts,
            'financialCategories' => $financialCategories,
            'ledgerEntries' => $ledgerEntries,
            'financial' => $canViewFinance ? [
                'income' => $netIncome,
                'expenses' => $netExpenses,
                'profit' => Decimal::subtract($netIncome, $netExpenses),
                'budget' => (string) $project->budget_amount,
                'currency' => $project->currency,
            ] : null,
            'contracts' => $contracts,
            'contractRevisions' => $contractRevisions,
            'contractMilestones' => $contractMilestones,
            'contractGuarantees' => $contractGuarantees,
            'documents' => $documents,
            'dailyLogs' => $dailyLogs,
            'valuations' => $valuations,
            'valuationPayments' => $valuationPayments,
            'wbsRevisions' => $wbsRevisions,
            'wbsStages' => $wbsStages,
            'stageAssignees' => $stageAssignees,
            'wbsStageChanges' => $wbsStageChanges,
            'stages' => $approvedWbsRevision
                ? DB::table('project_accounting_stages')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('project_id', $projectId)
                    ->where('wbs_revision_id', $approvedWbsRevision->id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get([
                        'id', 'project_id', 'wbs_revision_id', 'parent_stage_id', 'code', 'title', 'weight_percent',
                        DB::raw($canViewFinance ? 'budget_amount' : 'NULL as budget_amount'),
                        'planned_start_on', 'planned_finish_on', 'sort_order', 'status', 'approved_by', 'approved_at',
                    ])
                : collect(),
            'progressReports' => $progressReports,
        ];
    }

    /**
     * Return a bounded, privacy-safe stage breakdown for one authorized progress report.
     *
     * @return array<string, mixed>
     */
    public function assistantProgressReportDetails(
        int $workspaceId,
        int $projectId,
        int $reportId,
        User $actor,
        int $limit = 50,
    ): array {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $project = $this->project(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $projectId,
            false,
            $actor,
            (string) $membership->role,
        );

        if ($reportId < 1 || $limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'report_id' => 'شناسه گزارش یا محدودیت رکورد معتبر نیست.',
            ]);
        }

        $report = DB::table('project_accounting_progress_reports as reports')
            ->leftJoin('project_accounting_progress_reports as originals', function ($join): void {
                $join->on('originals.id', '=', 'reports.correction_of_id')
                    ->on('originals.tenant_id', '=', 'reports.tenant_id')
                    ->on('originals.workspace_id', '=', 'reports.workspace_id')
                    ->on('originals.project_id', '=', 'reports.project_id');
            })
            ->where('reports.tenant_id', $tenant->getKey())
            ->where('reports.workspace_id', $workspace->getKey())
            ->where('reports.project_id', $projectId)
            ->where('reports.id', $reportId)
            ->first([
                'reports.id',
                'reports.report_number',
                'reports.period_start',
                'reports.period_end',
                'reports.status',
                'reports.summary',
                'reports.weighted_physical_progress',
                'reports.weighted_financial_progress',
                'originals.report_number as correction_of_report_number',
                'reports.wbs_revision_id',
            ]);

        if ($report === null) {
            throw (new ModelNotFoundException)->setModel('Project progress report', [$reportId]);
        }

        $canViewFinance = $this->permissions->allows(
            $membership->role,
            'finance.view',
            (int) $workspace->getKey(),
        );

        $itemsQuery = DB::table('project_accounting_progress_items as items')
            ->join('project_accounting_stages as stages', function ($join): void {
                $join->on('stages.id', '=', 'items.stage_id')
                    ->on('stages.tenant_id', '=', 'items.tenant_id')
                    ->on('stages.workspace_id', '=', 'items.workspace_id')
                    ->on('stages.project_id', '=', 'items.project_id')
                    ->on('stages.wbs_revision_id', '=', 'items.wbs_revision_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->where('items.project_id', $projectId)
            ->where('items.progress_report_id', $reportId)
            ->where('items.wbs_revision_id', $report->wbs_revision_id);

        $itemsTotal = (clone $itemsQuery)->count();
        $items = $itemsQuery
            ->orderBy('stages.sort_order')
            ->orderBy('stages.id')
            ->limit($limit)
            ->get([
                'stages.code as stage_code',
                'stages.title as stage_title',
                'items.physical_progress_percent',
                'items.financial_progress_percent',
                'items.notes',
            ])
            ->map(static function (object $item) use ($canViewFinance): array {
                $row = [
                    'stage_code' => mb_substr((string) ($item->stage_code ?? ''), 0, 64, 'UTF-8'),
                    'stage_title' => mb_substr((string) ($item->stage_title ?? ''), 0, 180, 'UTF-8'),
                    'physical_progress_percent' => Decimal::add('0.0000', (string) ($item->physical_progress_percent ?? '0')),
                    'notes' => mb_substr((string) ($item->notes ?? ''), 0, 1000, 'UTF-8'),
                ];

                if ($canViewFinance && $item->financial_progress_percent !== null) {
                    $row['financial_progress_percent'] = Decimal::add('0.0000', (string) $item->financial_progress_percent);
                }

                return $row;
            })
            ->values()
            ->all();

        $result = [
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'report_id' => (int) $report->id,
            'report_number' => mb_substr((string) $report->report_number, 0, 64, 'UTF-8'),
            'period_start' => mb_substr((string) $report->period_start, 0, 10, 'UTF-8'),
            'period_end' => mb_substr((string) $report->period_end, 0, 10, 'UTF-8'),
            'status' => mb_substr((string) $report->status, 0, 24, 'UTF-8'),
            'summary' => mb_substr((string) $report->summary, 0, 1200, 'UTF-8'),
            'physical_progress_percent' => Decimal::add('0.0000', (string) ($report->weighted_physical_progress ?? '0')),
            'items_total' => $itemsTotal,
            'items_truncated' => $itemsTotal > count($items),
            'items' => $items,
        ];

        if ($canViewFinance && $report->weighted_financial_progress !== null) {
            $result['financial_progress_percent'] = Decimal::add('0.0000', (string) $report->weighted_financial_progress);
        }
        if ($report->correction_of_report_number !== null) {
            $result['correction_of_report_number'] = mb_substr((string) $report->correction_of_report_number, 0, 64, 'UTF-8');
        }

        return $result;
    }

    public function periodReport(int $workspaceId, User $actor, string $startsOn, string $endsOn): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, false, true);
        $startsOn = $this->strictDate($startsOn, 'starts_on');
        $endsOn = $this->strictDate($endsOn, 'ends_on');
        if ($startsOn === null || $endsOn === null || $endsOn < $startsOn) {
            throw ValidationException::withMessages(['ends_on' => 'بازه گزارش معتبر نیست.']);
        }

        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $branchIds = [];

        if (! $canViewAllBranches) {
            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenant->getKey())
                ->where('memberships.workspace_id', $workspace->getKey())
                ->where('memberships.user_id', $actor->getKey())
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->get([
                    'memberships.branch_id',
                    'memberships.role',
                    'branches.organization_id',
                ]);

            $directBranchIds = $branchMemberships
                ->filter(static fn (object $item): bool => in_array($item->role, ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'], true))
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $organizationIds = $branchMemberships
                ->where('role', 'organization_manager')
                ->pluck('organization_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($directBranchIds !== [] || $organizationIds !== []) {
                $branchIds = DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->where(static function ($query) use ($directBranchIds, $organizationIds): void {
                        if ($directBranchIds !== []) {
                            $query->whereIn('id', $directBranchIds);
                        }
                        if ($organizationIds !== []) {
                            $query->orWhereIn('organization_id', $organizationIds);
                        }
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        return DB::table('project_accounting_ledger_allocations as allocations')
            ->join('project_accounting_projects as projects', function ($join): void {
                $join->on('projects.id', '=', 'allocations.project_id')
                    ->on('projects.tenant_id', '=', 'allocations.tenant_id')
                    ->on('projects.workspace_id', '=', 'allocations.workspace_id');
            })
            ->leftJoin('project_accounting_ledger_allocations as reversed', function ($join): void {
                $join->on('reversed.id', '=', 'allocations.reverses_allocation_id')
                    ->on('reversed.tenant_id', '=', 'allocations.tenant_id')
                    ->on('reversed.workspace_id', '=', 'allocations.workspace_id');
            })
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'allocations.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'allocations.tenant_id')
                    ->on('entries.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->when(! $canViewAllBranches, function ($query) use ($branchIds): void {
                $query->where(function ($scope) use ($branchIds): void {
                    $scope->whereNull('projects.branch_id')->orWhereIn('projects.branch_id', $branchIds);
                });
            })
            ->whereBetween('entries.occurred_at', [$startsOn.' 00:00:00', $endsOn.' 23:59:59'])
            ->groupBy('projects.id', 'projects.code', 'projects.title', 'projects.currency')
            ->orderBy('projects.code')
            ->get([
                'projects.id as project_id',
                'projects.code',
                'projects.title',
                'projects.currency',
                DB::raw("SUM(CASE WHEN allocations.allocation_type = 'income' THEN allocations.allocated_amount WHEN allocations.allocation_type = 'reversal' AND reversed.allocation_type = 'income' THEN -allocations.allocated_amount ELSE 0 END) as income"),
                DB::raw("SUM(CASE WHEN allocations.allocation_type = 'expense' THEN allocations.allocated_amount WHEN allocations.allocation_type = 'reversal' AND reversed.allocation_type = 'expense' THEN -allocations.allocated_amount ELSE 0 END) as expenses"),
            ])
            ->map(function ($row): array {
                $income = (string) $row->income;
                $expenses = (string) $row->expenses;

                return [
                    'project_id' => (int) $row->project_id,
                    'code' => (string) $row->code,
                    'title' => (string) $row->title,
                    'currency' => (string) $row->currency,
                    'income' => $income,
                    'expenses' => $expenses,
                    'profit' => Decimal::subtract($income, $expenses),
                ];
            })
            ->all();
    }
}
