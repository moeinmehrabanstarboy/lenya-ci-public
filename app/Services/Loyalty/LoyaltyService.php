<?php

namespace App\Services\Loyalty;

use App\Jobs\AwardLoyaltyCampaignJob;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoyaltyService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
        private readonly EntitlementService $entitlements,
    ) {}

    private function context(int $workspaceId, User $actor, bool $write = false, bool $trustedOperation = false): array
    {
        $tenant = $this->currentTenant->require();
        $shouldLock = $write && DB::transactionLevel() > 0;

        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($shouldLock) {
            $accountQuery->lockForUpdate();
        }
        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $tenantMember = $accountIsEnabled && $tenantMembershipQuery->first(['user_id']) !== null;

        if (! $tenantMember) {
            throw new AuthorizationException('حساب فعال و عضویت فعال در Tenant لازم است.');
        }

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);
        if ($shouldLock) {
            $workspaceQuery->lockForUpdate();
        }
        $workspace = $workspaceQuery->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $membershipQuery->first(['role']);

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        // Trusted internal events run only after the originating operation has
        // authorized the actor (including its branch scope). Keep normal HTTP
        // access checks mandatory for all user-facing loyalty operations.
        if (! $trustedOperation) {
            $this->permissions->assert(
                $role,
                $write ? 'operations.manage' : 'operations.view',
                (int) $workspace->getKey(),
            );
            $this->workspaceWideAccess->assert(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $role,
                $write,
            );
        }

        return [$tenant, $workspace];
    }

    private function audit(int $tenantId, int $workspaceId, ?int $actorId, string $event, string $subject, int $subjectId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function scaledAmount(string $value): string
    {
        if (! preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', $value)) {
            throw ValidationException::withMessages(['amount' => 'مبلغ نامعتبر است.']);
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ltrim($whole.str_pad($fraction, 4, '0'), '0') ?: '0';
    }

    private function compareIntegerStrings(string $left, string $right): int
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';

        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }

    private function subtractIntegerStrings(string $left, string $right): string
    {
        $leftDigits = str_split($left);
        $rightDigits = str_split(str_pad($right, count($leftDigits), '0', STR_PAD_LEFT));
        $borrow = 0;

        for ($i = count($leftDigits) - 1; $i >= 0; $i--) {
            $digit = (int) $leftDigits[$i] - (int) $rightDigits[$i] - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $leftDigits[$i] = (string) ($digit < 0 ? $digit + 10 : $digit);
        }

        return ltrim(implode('', $leftDigits), '0') ?: '0';
    }

    private function divideIntegerStrings(string $dividend, string $divisor): string
    {
        $dividend = ltrim($dividend, '0') ?: '0';
        $divisor = ltrim($divisor, '0') ?: '0';

        if ($divisor === '0') {
            throw ValidationException::withMessages(['base_amount' => 'مبلغ پایه نباید صفر باشد.']);
        }

        $quotient = '';
        $remainder = '0';

        foreach (str_split($dividend) as $digit) {
            $remainder = ltrim(($remainder === '0' ? '' : $remainder).$digit, '0') ?: '0';
            $count = 0;

            while ($this->compareIntegerStrings($remainder, $divisor) >= 0) {
                $remainder = $this->subtractIntegerStrings($remainder, $divisor);
                $count++;
            }

            $quotient .= (string) $count;
        }

        return ltrim($quotient, '0') ?: '0';
    }

    private function multiplyIntegerString(string $value, int $factor): string
    {
        if ($factor < 0) {
            throw ValidationException::withMessages(['points' => 'ضریب امتیاز نامعتبر است.']);
        }

        $digits = str_split($value);
        $carry = 0;

        for ($i = count($digits) - 1; $i >= 0; $i--) {
            $product = ((int) $digits[$i] * $factor) + $carry;
            $digits[$i] = (string) ($product % 10);
            $carry = intdiv($product, 10);
        }

        while ($carry > 0) {
            array_unshift($digits, (string) ($carry % 10));
            $carry = intdiv($carry, 10);
        }

        return ltrim(implode('', $digits), '0') ?: '0';
    }

    private function boundedPoints(string $value): int
    {
        if (strlen($value) > 18) {
            throw ValidationException::withMessages(['points' => 'تعداد امتیاز از محدوده مجاز سیستم بیشتر است.']);
        }

        return (int) $value;
    }

    private function multiplyIntegerStrings(string $left, string $right): string
    {
        $a = str_split(ltrim($left, '0') ?: '0');
        $b = str_split(ltrim($right, '0') ?: '0');
        $digits = array_fill(0, count($a) + count($b), 0);

        for ($i = count($a) - 1; $i >= 0; $i--) {
            for ($j = count($b) - 1; $j >= 0; $j--) {
                $digits[$i + $j + 1] += (int) $a[$i] * (int) $b[$j];
            }
        }

        for ($i = count($digits) - 1; $i > 0; $i--) {
            $digits[$i - 1] += intdiv($digits[$i], 10);
            $digits[$i] %= 10;
        }

        return ltrim(implode('', $digits), '0') ?: '0';
    }

    private function formatScaledAmount(string $value): string
    {
        $value = str_pad(ltrim($value, '0') ?: '0', 5, '0', STR_PAD_LEFT);

        return substr($value, 0, -4).'.'.substr($value, -4);
    }

    private function proportionalAmount(string $part, string $whole, string $total): string
    {
        if (Decimal::compare($whole, '0.0000') <= 0) {
            return '0.0000';
        }

        $scaled = $this->divideIntegerStrings(
            $this->multiplyIntegerStrings($this->scaledAmount($part), $this->scaledAmount($total)),
            $this->scaledAmount($whole),
        );

        return $this->formatScaledAmount($scaled);
    }

    private function appendLedger(
        object $tenant,
        Workspace $workspace,
        object $membership,
        string $type,
        int $delta,
        string $sourceType,
        ?int $sourceId,
        string $key,
        ?int $actorId,
        ?int $reversesEntryId = null,
        ?string $expiresAt = null,
        array $metadata = [],
    ): int {
        $next = (int) $membership->points_balance + $delta;

        $ledgerEntryId = (int) DB::table('loyalty_points_ledger')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'membership_id' => $membership->id,
            'entry_type' => $type,
            'points_delta' => $delta,
            'balance_after' => $next,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'idempotency_key' => $key,
            'reverses_entry_id' => $reversesEntryId,
            'expires_at' => $expiresAt,
            'created_by' => $actorId,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $membership->id)
            ->update(['points_balance' => $next, 'updated_at' => now()]);

        $membership->points_balance = $next;

        return $ledgerEntryId;
    }

    private function refreshTier(object $tenant, Workspace $workspace, object $membership): void
    {
        $tier = DB::table('loyalty_tiers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('minimum_points', '<=', $membership->points_balance)
            ->where('minimum_lifetime_spend', '<=', $membership->lifetime_spend)
            ->orderByDesc('minimum_points')
            ->orderByDesc('minimum_lifetime_spend')
            ->orderBy('sort_order')
            ->first();

        DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $membership->id)
            ->update(['tier_id' => $tier?->id, 'updated_at' => now()]);
    }

    public function configureProgram(int $workspaceId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            if (Decimal::compare((string) $data['base_amount'], '0.0000') <= 0) {
                throw ValidationException::withMessages(['base_amount' => 'مبلغ پایه امتیاز باید بیشتر از صفر باشد.']);
            }

            $values = [
                'name' => trim($data['name']),
                'points_per_base_amount' => (int) $data['points_per_base_amount'],
                'base_amount' => (string) $data['base_amount'],
                'point_value_amount' => (string) ($data['point_value_amount'] ?? '0.0000'),
                'currency' => strtoupper((string) $data['currency']),
                'points_expire_days' => $data['points_expire_days'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? false),
                'updated_at' => now(),
            ];

            $existing = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing) {
                DB::table('loyalty_programs')->where('id', $existing->id)->update($values);
                $id = (int) $existing->id;
            } else {
                $id = (int) DB::table('loyalty_programs')->insertGetId([
                    ...$values,
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'created_at' => now(),
                ]);
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.program.updated', 'loyalty_program', $id);
        });
    }

    public function storeTier(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $id = DB::table('loyalty_tiers')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'minimum_points' => (int) $data['minimum_points'],
                'minimum_lifetime_spend' => (string) ($data['minimum_lifetime_spend'] ?? '0.0000'),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'benefits' => json_encode($data['benefits'] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.tier.created', 'loyalty_tier', $id);

            return $id;
        });
    }

    /**
     * Acquire the actor's effective Workspace write scope before an API
     * controller locks its token and idempotency rows.
     */
    public function lockApiEnrollmentContext(int $workspaceId, User $actor): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \\LogicException('API loyalty authorization must run inside the idempotency transaction.');
        }

        $this->context($workspaceId, $actor, true);
    }

    public function enroll(int $workspaceId, int $partyId, User $actor): int
    {
        return DB::transaction(function () use ($workspaceId, $partyId, $actor): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $party = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->where('status', 'active')
                ->whereIn('type', ['customer', 'both'])
                ->lockForUpdate()
                ->first();

            if (! $party) {
                throw ValidationException::withMessages(['party_id' => 'مشتری فعال و معتبری برای عضویت انتخاب نشده است.']);
            }

            $existing = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('party_id', $partyId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->status !== 'active') {
                    DB::table('loyalty_memberships')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $existing->id)
                        ->update(['status' => 'active', 'updated_at' => now()]);
                    $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.membership.reactivated', 'loyalty_membership', (int) $existing->id);
                    $memberNumber = (string) $existing->member_number;

                    app(SmsService::class)->queueEvent(
                        $workspaceId,
                        $partyId,
                        $actor,
                        'loyalty.member.reactivated',
                        (int) $existing->id,
                        ['member_number' => $memberNumber],
                    );

                    app(WebhookService::class)->queueEvent(
                        $workspaceId,
                        $actor,
                        'loyalty.member.reactivated',
                        (int) $existing->id,
                        [
                            'membership_id' => (int) $existing->id,
                            'member_number' => $memberNumber,
                            'customer_id' => $partyId,
                            'reactivated_at' => now()->toIso8601String(),
                        ],
                    );
                }

                return (int) $existing->id;
            }

            $id = DB::table('loyalty_memberships')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'member_number' => 'LC-'.strtoupper(bin2hex(random_bytes(6))),
                'status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.membership.enrolled', 'loyalty_membership', $id);
            $memberNumber = (string) DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $id)
                ->value('member_number');

            app(SmsService::class)->queueEvent(
                $workspaceId,
                $partyId,
                $actor,
                'loyalty.member.enrolled',
                $id,
                ['member_number' => $memberNumber],
            );

            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'loyalty.member.enrolled',
                $id,
                [
                    'membership_id' => $id,
                    'member_number' => $memberNumber,
                    'customer_id' => $partyId,
                    'enrolled_at' => now()->toIso8601String(),
                ],
            );

            return $id;
        });
    }

    /**
     * Return bounded loyalty program configuration and aggregate statistics without member records.
     *
     * @return array<string, mixed>
     */
    public function assistantOverview(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = static fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        $programRow = $scope(DB::table('loyalty_programs'))->first([
            'name',
            'points_per_base_amount',
            'base_amount',
            'currency',
            'points_expire_days',
            'is_active',
        ]);

        $tiersQuery = $scope(DB::table('loyalty_tiers'));
        $totalTiers = (clone $tiersQuery)->count();
        $tiers = (clone $tiersQuery)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(100)
            ->get(['code', 'name', 'minimum_points', 'sort_order', 'benefits', 'is_active'])
            ->map(static function (object $tier): array {
                $benefits = is_array($tier->benefits)
                    ? $tier->benefits
                    : (json_decode((string) $tier->benefits, true) ?: []);

                return [
                    'code' => mb_substr((string) $tier->code, 0, 24, 'UTF-8'),
                    'name' => mb_substr((string) $tier->name, 0, 100, 'UTF-8'),
                    'minimum_points' => (int) $tier->minimum_points,
                    'sort_order' => (int) $tier->sort_order,
                    'benefits' => array_values(array_filter(
                        array_map(
                            static fn ($benefit): string => mb_substr((string) $benefit, 0, 180, 'UTF-8'),
                            is_array($benefits) ? $benefits : [],
                        ),
                        static fn (string $benefit): bool => $benefit !== '',
                    )),
                    'is_active' => (bool) $tier->is_active,
                ];
            })
            ->values()
            ->all();

        $rewardsQuery = $scope(DB::table('loyalty_rewards'));
        $totalRewards = (clone $rewardsQuery)->count();
        $rewards = (clone $rewardsQuery)
            ->orderBy('name')
            ->orderBy('id')
            ->limit(100)
            ->get(['code', 'name', 'points_cost', 'currency', 'usage_limit', 'is_active', 'starts_at', 'ends_at'])
            ->map(static fn (object $reward): array => [
                'code' => mb_substr((string) $reward->code, 0, 24, 'UTF-8'),
                'name' => mb_substr((string) $reward->name, 0, 120, 'UTF-8'),
                'points_cost' => (int) $reward->points_cost,
                'currency' => strtoupper(mb_substr((string) $reward->currency, 0, 3, 'UTF-8')),
                'usage_limit' => $reward->usage_limit === null ? 0 : (int) $reward->usage_limit,
                'is_active' => (bool) $reward->is_active,
                'starts_at' => mb_substr((string) ($reward->starts_at ?? ''), 0, 40, 'UTF-8'),
                'ends_at' => mb_substr((string) ($reward->ends_at ?? ''), 0, 40, 'UTF-8'),
            ])
            ->values()
            ->all();

        $campaignStats = $scope(DB::table('loyalty_points_ledger'))
            ->where('source_type', 'campaign')
            ->where('entry_type', 'campaign_bonus')
            ->whereNotNull('source_id')
            ->select('source_id')
            ->selectRaw('COUNT(DISTINCT membership_id) as awarded_members')
            ->selectRaw('COALESCE(SUM(points_delta), 0) as points_awarded')
            ->groupBy('source_id')
            ->get()
            ->keyBy('source_id');

        $campaignsQuery = $scope(DB::table('loyalty_campaigns'));
        $totalCampaigns = (clone $campaignsQuery)->count();
        $campaigns = (clone $campaignsQuery)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'name', 'status', 'bonus_points', 'starts_at', 'ends_at'])
            ->map(static function (object $campaign) use ($campaignStats): array {
                $stats = $campaignStats->get($campaign->id);

                return [
                    'name' => mb_substr((string) $campaign->name, 0, 120, 'UTF-8'),
                    'status' => mb_substr((string) $campaign->status, 0, 32, 'UTF-8'),
                    'bonus_points' => (int) $campaign->bonus_points,
                    'starts_at' => mb_substr((string) ($campaign->starts_at ?? ''), 0, 40, 'UTF-8'),
                    'ends_at' => mb_substr((string) ($campaign->ends_at ?? ''), 0, 40, 'UTF-8'),
                    'awarded_members' => (int) ($stats->awarded_members ?? 0),
                    'points_awarded' => (int) ($stats->points_awarded ?? 0),
                ];
            })
            ->values()
            ->all();

        $activeMembers = $scope(DB::table('loyalty_memberships'))
            ->where('status', 'active')
            ->count();
        $pointsEarned = (int) $scope(DB::table('loyalty_points_ledger'))
            ->where('points_delta', '>', 0)
            ->sum('points_delta');
        $pointsSpent = (int) abs((int) $scope(DB::table('loyalty_points_ledger'))
            ->whereIn('entry_type', ['redemption', 'expiry', 'return_reversal'])
            ->sum('points_delta'));
        $activeCampaignCount = $scope(DB::table('loyalty_campaigns'))
            ->where('status', 'active')
            ->count();

        $tierDistribution = DB::table('loyalty_memberships')
            ->where('loyalty_memberships.tenant_id', $tenant->getKey())
            ->where('loyalty_memberships.workspace_id', $workspace->getKey())
            ->leftJoin('loyalty_tiers', function ($join): void {
                $join->on('loyalty_tiers.id', '=', 'loyalty_memberships.tier_id')
                    ->on('loyalty_tiers.tenant_id', '=', 'loyalty_memberships.tenant_id')
                    ->on('loyalty_tiers.workspace_id', '=', 'loyalty_memberships.workspace_id');
            })
            ->where('loyalty_memberships.status', 'active')
            ->selectRaw("COALESCE(loyalty_tiers.name, 'بدون سطح') as tier_name")
            ->selectRaw('COUNT(*) as members_count')
            ->groupBy('loyalty_tiers.name')
            ->orderByDesc('members_count')
            ->limit(100)
            ->get()
            ->map(static fn (object $row): array => [
                'tier_name' => mb_substr((string) $row->tier_name, 0, 100, 'UTF-8'),
                'members_count' => (int) $row->members_count,
            ])
            ->values()
            ->all();

        $ledgerBreakdown = $scope(DB::table('loyalty_points_ledger'))
            ->select('entry_type')
            ->selectRaw('COUNT(*) as entries_count')
            ->selectRaw('COALESCE(SUM(points_delta), 0) as points_total')
            ->groupBy('entry_type')
            ->orderBy('entry_type')
            ->limit(50)
            ->get()
            ->map(static fn (object $row): array => [
                'entry_type' => mb_substr((string) $row->entry_type, 0, 40, 'UTF-8'),
                'entries_count' => (int) $row->entries_count,
                'points_total' => (int) $row->points_total,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'program_configured' => $programRow !== null,
            'program' => [
                'name' => mb_substr((string) ($programRow->name ?? ''), 0, 120, 'UTF-8'),
                'points_per_base_amount' => (int) ($programRow->points_per_base_amount ?? 0),
                'base_amount' => (string) ($programRow->base_amount ?? '0.0000'),
                'currency' => strtoupper(mb_substr((string) ($programRow->currency ?? ''), 0, 3, 'UTF-8')),
                'points_expire_days' => $programRow?->points_expire_days === null ? 0 : (int) $programRow->points_expire_days,
                'is_active' => (bool) ($programRow->is_active ?? false),
            ],
            'tiers' => $tiers,
            'rewards' => $rewards,
            'campaigns' => $campaigns,
            'tiers_truncated' => $totalTiers > count($tiers),
            'rewards_truncated' => $totalRewards > count($rewards),
            'campaigns_truncated' => $totalCampaigns > count($campaigns),
            'summary' => [
                'active_members' => $activeMembers,
                'points_earned' => $pointsEarned,
                'points_spent' => $pointsSpent,
                'active_campaigns' => $activeCampaignCount,
                'points_outstanding' => (int) $scope(DB::table('loyalty_memberships'))->sum('points_balance'),
                'members_in_debt' => $scope(DB::table('loyalty_memberships'))->where('points_balance', '<', 0)->count(),
            ],
            'analytics' => [
                'tier_distribution' => $tierDistribution,
                'ledger_breakdown' => $ledgerBreakdown,
            ],
        ];
    }

    /**
     * Return a minimal, privacy-safe loyalty balance for one exact membership code.
     *
     * @return array{member_number: string, status: string, points_balance: int, tier_name: string, joined_at: string}
     */
    public function assistantMemberBalance(int $workspaceId, string $memberNumber, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);

        $member = DB::table('loyalty_memberships as memberships')
            ->leftJoin('loyalty_tiers as tiers', function ($join): void {
                $join->on('tiers.id', '=', 'memberships.tier_id')
                    ->on('tiers.tenant_id', '=', 'memberships.tenant_id')
                    ->on('tiers.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.member_number', $memberNumber)
            ->first([
                'memberships.member_number',
                'memberships.status',
                'memberships.points_balance',
                'memberships.joined_at',
                'tiers.name as tier_name',
            ]);

        abort_unless($member, 404);

        return [
            'member_number' => (string) $member->member_number,
            'status' => (string) $member->status,
            'points_balance' => (int) $member->points_balance,
            'tier_name' => mb_substr((string) ($member->tier_name ?? ''), 0, 100, 'UTF-8'),
            'joined_at' => mb_substr((string) ($member->joined_at ?? ''), 0, 40, 'UTF-8'),
        ];
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey());

        $program = $scope(DB::table('loyalty_programs'))->first();
        $campaignStats = $scope(DB::table('loyalty_points_ledger'))
            ->where('source_type', 'campaign')
            ->where('entry_type', 'campaign_bonus')
            ->whereNotNull('source_id')
            ->select('source_id')
            ->selectRaw('COUNT(DISTINCT membership_id) as awarded_members')
            ->selectRaw('COALESCE(SUM(points_delta), 0) as points_awarded')
            ->groupBy('source_id')
            ->get()
            ->keyBy('source_id');

        $campaigns = $scope(DB::table('loyalty_campaigns'))
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(static function (object $campaign) use ($campaignStats): array {
                $values = (array) $campaign;
                $filters = is_array($campaign->audience_filters)
                    ? $campaign->audience_filters
                    : (json_decode((string) $campaign->audience_filters, true) ?: []);
                $stats = $campaignStats->get($campaign->id);
                $values['awarded_members'] = (int) ($stats->awarded_members ?? 0);
                $values['points_awarded'] = (int) ($stats->points_awarded ?? 0);
                $values['audience_filters'] = [
                    'tier_ids' => array_values(array_map('intval', $filters['tier_ids'] ?? [])),
                    'minimum_lifetime_spend' => $filters['minimum_lifetime_spend'] ?? null,
                    'minimum_points_balance' => isset($filters['minimum_points_balance'])
                        ? (int) $filters['minimum_points_balance']
                        : null,
                ];

                return $values;
            });

        $members = $scope(DB::table('loyalty_memberships'))
            ->join('operations_parties', function ($join): void {
                $join->on('operations_parties.id', '=', 'loyalty_memberships.party_id')
                    ->on('operations_parties.tenant_id', '=', 'loyalty_memberships.tenant_id')
                    ->on('operations_parties.workspace_id', '=', 'loyalty_memberships.workspace_id');
            })
            ->leftJoin('loyalty_tiers', function ($join): void {
                $join->on('loyalty_tiers.id', '=', 'loyalty_memberships.tier_id')
                    ->on('loyalty_tiers.tenant_id', '=', 'loyalty_memberships.tenant_id')
                    ->on('loyalty_tiers.workspace_id', '=', 'loyalty_memberships.workspace_id');
            })
            ->select(
                'loyalty_memberships.id', 'loyalty_memberships.member_number', 'loyalty_memberships.status',
                'loyalty_memberships.points_balance', 'loyalty_memberships.lifetime_points_earned',
                'loyalty_memberships.lifetime_points_redeemed', 'loyalty_memberships.lifetime_spend',
                'loyalty_memberships.joined_at', 'operations_parties.id as party_id', 'operations_parties.name',
                'operations_parties.phone', 'operations_parties.email', 'loyalty_tiers.name as tier_name',
            )
            ->orderByDesc('loyalty_memberships.points_balance')
            ->paginate(20)
            ->withQueryString();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'program' => $program,
            'tiers' => $scope(DB::table('loyalty_tiers'))->orderBy('sort_order')->get(),
            'rewards' => $scope(DB::table('loyalty_rewards'))->orderBy('name')->get(),
            'campaigns' => $campaigns,
            'members' => $members,
            'summary' => [
                'members' => $scope(DB::table('loyalty_memberships'))->where('status', 'active')->count(),
                'pointsEarned' => (int) $scope(DB::table('loyalty_points_ledger'))->where('points_delta', '>', 0)->sum('points_delta'),
                'pointsSpent' => (int) abs((int) $scope(DB::table('loyalty_points_ledger'))->whereIn('entry_type', ['redemption', 'expiry', 'return_reversal'])->sum('points_delta')),
                'activeCampaigns' => $scope(DB::table('loyalty_campaigns'))->where('status', 'active')->count(),
                'customerLifetimeValue' => (string) $scope(DB::table('loyalty_memberships'))->where('status', 'active')->sum('lifetime_spend'),
            ],
            'analytics' => [
                'pointsOutstanding' => (int) $scope(DB::table('loyalty_memberships'))->sum('points_balance'),
                'membersInDebt' => $scope(DB::table('loyalty_memberships'))->where('points_balance', '<', 0)->count(),
                'tierDistribution' => $scope(DB::table('loyalty_memberships'))
                    ->leftJoin('loyalty_tiers', function ($join): void {
                        $join->on('loyalty_tiers.id', '=', 'loyalty_memberships.tier_id')
                            ->on('loyalty_tiers.tenant_id', '=', 'loyalty_memberships.tenant_id')
                            ->on('loyalty_tiers.workspace_id', '=', 'loyalty_memberships.workspace_id');
                    })
                    ->where('loyalty_memberships.status', 'active')
                    ->selectRaw("COALESCE(loyalty_tiers.name, 'بدون سطح') as tier_name")
                    ->selectRaw('COUNT(*) as members_count')
                    ->groupBy('loyalty_tiers.name')
                    ->orderByDesc('members_count')
                    ->get(),
                'topMembers' => $scope(DB::table('loyalty_memberships'))
                    ->join('operations_parties', function ($join): void {
                        $join->on('operations_parties.id', '=', 'loyalty_memberships.party_id')
                            ->on('operations_parties.tenant_id', '=', 'loyalty_memberships.tenant_id')
                            ->on('operations_parties.workspace_id', '=', 'loyalty_memberships.workspace_id');
                    })
                    ->where('loyalty_memberships.status', 'active')
                    ->orderByDesc('loyalty_memberships.lifetime_spend')
                    ->limit(5)
                    ->get([
                        'loyalty_memberships.id',
                        'loyalty_memberships.points_balance',
                        'loyalty_memberships.lifetime_spend',
                        'operations_parties.name',
                    ]),
                'ledgerBreakdown' => $scope(DB::table('loyalty_points_ledger'))
                    ->select('entry_type')
                    ->selectRaw('COUNT(*) as entries_count')
                    ->selectRaw('COALESCE(SUM(points_delta), 0) as points_total')
                    ->groupBy('entry_type')
                    ->orderBy('entry_type')
                    ->get(),
            ],
        ];
    }

    public function awardForPostedSale(int $workspaceId, int $saleOrderId, User $actor, bool $trustedOperation = false): void
    {
        DB::transaction(function () use ($workspaceId, $saleOrderId, $actor, $trustedOperation): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $trustedOperation);
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->where('status', 'posted')
                ->lockForUpdate()
                ->first();

            if (! $order || ! $order->party_id) {
                return;
            }

            $program = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->first();

            if (! $program) {
                return;
            }

            $membership = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('party_id', $order->party_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $membership) {
                return;
            }

            $key = 'sale:'.$saleOrderId;
            if (DB::table('loyalty_points_ledger')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('idempotency_key', $key)->exists()) {
                return;
            }

            $blocks = $this->divideIntegerStrings($this->scaledAmount((string) $order->total_amount), $this->scaledAmount((string) $program->base_amount));
            $points = $this->boundedPoints($this->multiplyIntegerString($blocks, (int) $program->points_per_base_amount));

            DB::table('loyalty_memberships')->where('id', $membership->id)->update([
                'lifetime_points_earned' => (int) $membership->lifetime_points_earned + $points,
                'lifetime_spend' => Decimal::add((string) $membership->lifetime_spend, (string) $order->total_amount),
                'updated_at' => now(),
            ]);
            $membership->lifetime_points_earned = (int) $membership->lifetime_points_earned + $points;
            $membership->lifetime_spend = Decimal::add((string) $membership->lifetime_spend, (string) $order->total_amount);

            $expiresAt = $program->points_expire_days
                ? now()->addDays((int) $program->points_expire_days)->toDateTimeString()
                : null;
            $this->appendLedger($tenant, $workspace, $membership, 'earned', $points, 'sale', $saleOrderId, $key, $actor->getKey(), null, $expiresAt, [
                'sale_number' => $order->number,
                'amount' => (string) $order->total_amount,
                'currency' => $order->currency,
            ]);

            $this->refreshTier($tenant, $workspace, $membership);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.points.earned', 'loyalty_membership', (int) $membership->id, ['sale_order_id' => $saleOrderId, 'points' => $points]);
            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'loyalty.points.earned',
                $saleOrderId,
                [
                    'membership_id' => (int) $membership->id,
                    'member_number' => (string) $membership->member_number,
                    'sale_id' => $saleOrderId,
                    'sale_number' => (string) $order->number,
                    'points_earned' => $points,
                    'points_balance' => (int) $membership->points_balance,
                    'currency' => (string) $order->currency,
                    'occurred_at' => now()->toIso8601String(),
                ],
                $trustedOperation,
            );

            app(SmsService::class)->queueEvent(
                $workspaceId,
                (int) $membership->party_id,
                $actor,
                'loyalty.points.earned',
                $saleOrderId,
                [
                    'member_number' => (string) $membership->member_number,
                    'sale_number' => (string) $order->number,
                    'points_earned' => $points,
                    'points_balance' => (int) $membership->points_balance,
                ],
                $trustedOperation,
            );
        });
    }

    public function redeemForSale(
        int $workspaceId,
        int $saleOrderId,
        User $actor,
        int $points,
        string $idempotencyKey,
        ?int $rewardId = null,
        bool $trustedOperation = false,
    ): string {
        if ($points < 1 && $rewardId === null) {
            return '0.0000';
        }

        if (! preg_match('/^[A-Za-z0-9._:-]{16,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'کلید مصرف امتیاز معتبر نیست.']);
        }

        return DB::transaction(function () use ($workspaceId, $saleOrderId, $actor, $points, $idempotencyKey, $rewardId, $trustedOperation): string {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $trustedOperation);
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order || $order->status !== 'draft' || ! $order->party_id) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برای این سفارش امکان مصرف امتیاز وجود ندارد.']);
            }

            if (DB::table('loyalty_redemptions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->exists()) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برای این سفارش قبلاً امتیاز مصرف شده است.']);
            }

            $program = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->first();

            $membership = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('party_id', $order->party_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $program || ! $membership) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برنامه فعال یا عضویت دارای امکان مصرف امتیاز وجود ندارد.']);
            }

            $reward = null;
            if ($rewardId !== null) {
                $reward = DB::table('loyalty_rewards')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $rewardId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $reward
                    || ($reward->starts_at !== null && now()->lessThan($reward->starts_at))
                    || ($reward->ends_at !== null && now()->greaterThan($reward->ends_at))
                    || ($reward->usage_limit !== null && (int) $reward->usage_count >= (int) $reward->usage_limit)
                    || strtoupper((string) $reward->currency) !== strtoupper((string) $order->currency)) {
                    throw ValidationException::withMessages(['reward_id' => 'پاداش انتخاب‌شده فعال، معتبر یا قابل استفاده نیست.']);
                }

                $points = (int) $reward->points_cost;
                $discount = (string) $reward->discount_amount;
            } else {
                if (Decimal::compare((string) $program->point_value_amount, '0.0000') <= 0) {
                    throw ValidationException::withMessages(['loyalty_points_redeemed' => 'ارزش مصرف امتیاز در برنامه فعال تعریف نشده است.']);
                }

                $discount = Decimal::multiply((string) $points, (string) $program->point_value_amount);
            }

            if ($points < 1 || $points > (int) $membership->points_balance) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'موجودی امتیاز مشتری کافی نیست.']);
            }

            if (Decimal::compare($discount, (string) $order->total_amount) > 0) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'ارزش پاداش از مبلغ سفارش بیشتر است.']);
            }

            $redemptionId = (int) DB::table('loyalty_redemptions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'membership_id' => $membership->id,
                'sale_order_id' => $saleOrderId,
                'reward_id' => $reward?->id,
                'points_cost' => $points,
                'discount_amount' => $discount,
                'currency' => $order->currency,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor->getKey(),
                'redeemed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->appendLedger($tenant, $workspace, $membership, 'redemption', -$points, 'sale', $saleOrderId, 'redemption:'.$saleOrderId, $actor->getKey(), null, null, [
                'redemption_id' => $redemptionId,
                'discount_amount' => $discount,
                'currency' => $order->currency,
                'reward_id' => $reward?->id,
            ]);

            DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $membership->id)
                ->update([
                    'lifetime_points_redeemed' => (int) $membership->lifetime_points_redeemed + $points,
                    'updated_at' => now(),
                ]);

            if ($reward) {
                DB::table('loyalty_rewards')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $reward->id)
                    ->increment('usage_count');
            }

            DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->update([
                    'total_amount' => Decimal::subtract((string) $order->total_amount, $discount),
                    'loyalty_points_redeemed' => $points,
                    'loyalty_discount_amount' => $discount,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.points.redeemed', 'loyalty_redemption', $redemptionId, [
                'sale_order_id' => $saleOrderId,
                'points' => $points,
                'discount_amount' => $discount,
                'reward_id' => $reward?->id,
            ]);
            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'loyalty.points.redeemed',
                $redemptionId,
                [
                    'membership_id' => (int) $membership->id,
                    'member_number' => (string) $membership->member_number,
                    'redemption_id' => $redemptionId,
                    'sale_id' => $saleOrderId,
                    'points_redeemed' => $points,
                    'points_balance' => (int) $membership->points_balance,
                    'discount_amount' => (string) $discount,
                    'currency' => (string) $order->currency,
                    'reward_id' => $reward?->id === null ? null : (int) $reward->id,
                    'occurred_at' => now()->toIso8601String(),
                ],
                $trustedOperation,
            );

            app(SmsService::class)->queueEvent(
                $workspaceId,
                (int) $membership->party_id,
                $actor,
                'loyalty.points.redeemed',
                $redemptionId,
                [
                    'member_number' => (string) $membership->member_number,
                    'points_redeemed' => $points,
                    'points_balance' => (int) $membership->points_balance,
                    'discount_amount' => (string) $discount,
                    'currency' => (string) $order->currency,
                ],
                $trustedOperation,
            );

            return $discount;
        });
    }

    public function storeReward(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            if (Decimal::compare((string) $data['discount_amount'], '0.0000') <= 0) {
                throw ValidationException::withMessages(['discount_amount' => 'مبلغ تخفیف باید بیشتر از صفر باشد.']);
            }

            $id = (int) DB::table('loyalty_rewards')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'points_cost' => (int) $data['points_cost'],
                'discount_amount' => (string) $data['discount_amount'],
                'currency' => strtoupper((string) $data['currency']),
                'usage_limit' => $data['usage_limit'] ?? null,
                'usage_count' => 0,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.reward.created', 'loyalty_reward', $id);

            return $id;
        });
    }

    public function setRewardActive(int $workspaceId, int $rewardId, User $actor, bool $active): void
    {
        DB::transaction(function () use ($workspaceId, $rewardId, $actor, $active): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $reward = DB::table('loyalty_rewards')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $rewardId)
                ->lockForUpdate()
                ->first();

            if (! $reward) {
                throw ValidationException::withMessages([
                    'reward' => 'پاداش موردنظر در این فضای کاری پیدا نشد.',
                ]);
            }

            if ((bool) $reward->is_active === $active) {
                return;
            }

            if ($active && (
                ($reward->ends_at !== null && now()->greaterThanOrEqualTo($reward->ends_at))
                || ($reward->usage_limit !== null && (int) $reward->usage_count >= (int) $reward->usage_limit)
            )) {
                throw ValidationException::withMessages([
                    'reward' => 'پاداش منقضی‌شده یا دارای سقف مصرف تکمیل‌شده قابل فعال‌سازی نیست.',
                ]);
            }

            DB::table('loyalty_rewards')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $rewardId)
                ->update(['is_active' => $active, 'updated_at' => now()]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                $active ? 'loyalty.reward.activated' : 'loyalty.reward.deactivated',
                'loyalty_reward',
                $rewardId,
                ['is_active' => $active],
            );
        });
    }

    public function setMembershipStatus(int $workspaceId, int $membershipId, User $actor, string $status): void
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['status' => 'وضعیت عضویت معتبر نیست.']);
        }

        DB::transaction(function () use ($workspaceId, $membershipId, $actor, $status): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $member = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $membershipId)
                ->lockForUpdate()
                ->first();

            abort_unless($member, 404);

            if ($member->status === $status) {
                return;
            }

            DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $membershipId)
                ->update(['status' => $status, 'updated_at' => now()]);

            $event = $status === 'active'
                ? 'loyalty.membership.reactivated'
                : 'loyalty.membership.deactivated';
            $integrationEvent = $status === 'active'
                ? 'loyalty.member.reactivated'
                : 'loyalty.member.deactivated';

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                $event,
                'loyalty_membership',
                $membershipId,
                ['previous_status' => $member->status, 'status' => $status],
            );

            $payload = [
                'membership_id' => $membershipId,
                'member_number' => (string) $member->member_number,
                'customer_id' => (int) $member->party_id,
                ($status === 'active' ? 'reactivated_at' : 'deactivated_at') => now()->toIso8601String(),
            ];

            app(SmsService::class)->queueEvent(
                $workspaceId,
                (int) $member->party_id,
                $actor,
                $integrationEvent,
                $membershipId,
                ['member_number' => (string) $member->member_number],
            );

            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                $integrationEvent,
                $membershipId,
                $payload,
            );
        });
    }

    public function storeCampaign(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $programActive = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->exists();

            if (! $programActive) {
                throw ValidationException::withMessages([
                    'campaign' => 'برای ساخت کمپین، ابتدا برنامه وفاداری را فعال کنید.',
                ]);
            }

            $audience = is_array($data['audience'] ?? null) ? $data['audience'] : [];
            $tierIds = array_values(array_unique(array_map('intval', $audience['tier_ids'] ?? [])));

            if ($tierIds !== []) {
                $activeTierCount = DB::table('loyalty_tiers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->whereIn('id', $tierIds)
                    ->count();

                if ($activeTierCount !== count($tierIds)) {
                    throw ValidationException::withMessages([
                        'audience.tier_ids' => 'یکی از سطح‌های انتخاب‌شده وجود ندارد یا غیرفعال است.',
                    ]);
                }
            }

            $audienceFilters = array_filter([
                'tier_ids' => $tierIds,
                'minimum_lifetime_spend' => filled($audience['minimum_lifetime_spend'] ?? null)
                    ? (string) $audience['minimum_lifetime_spend']
                    : null,
                'minimum_points_balance' => filled($audience['minimum_points_balance'] ?? null)
                    ? (int) $audience['minimum_points_balance']
                    : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== []);

            $id = (int) DB::table('loyalty_campaigns')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => trim($data['name']),
                'description' => $data['description'] ?? null,
                'bonus_points' => (int) $data['bonus_points'],
                'audience_filters' => json_encode($audienceFilters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.campaign.created', 'loyalty_campaign', $id);

            return $id;
        });
    }

    public function activateCampaign(int $workspaceId, int $campaignId, User $actor): int
    {
        return DB::transaction(function () use ($workspaceId, $campaignId, $actor): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $campaign = DB::table('loyalty_campaigns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign || ! in_array($campaign->status, ['draft', 'failed'], true)) {
                throw ValidationException::withMessages(['campaign' => 'کمپین در وضعیت فعلی قابل فعال‌سازی یا اجرای مجدد نیست.']);
            }

            if ($campaign->ends_at !== null && now()->greaterThanOrEqualTo($campaign->ends_at)) {
                throw ValidationException::withMessages(['campaign' => 'زمان پایان کمپین گذشته است.']);
            }

            $programActive = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->exists();

            if (! $programActive) {
                throw ValidationException::withMessages([
                    'campaign' => 'برای فعال‌سازی کمپین، برنامه وفاداری باید فعال باشد.',
                ]);
            }

            DB::table('loyalty_campaigns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $campaignId)
                ->update(['status' => 'active', 'updated_at' => now()]);

            $job = AwardLoyaltyCampaignJob::dispatch($campaignId);
            if ($campaign->starts_at !== null && now()->lessThan($campaign->starts_at)) {
                $job->delay(Carbon::parse($campaign->starts_at));
            }
            $job->afterCommit();

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.campaign.activated', 'loyalty_campaign', $campaignId);

            return $campaignId;
        });
    }

    public function cancelCampaign(int $workspaceId, int $campaignId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $campaignId, $actor): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $campaign = DB::table('loyalty_campaigns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign || $campaign->status !== 'active') {
                throw ValidationException::withMessages([
                    'campaign' => 'فقط کمپین فعال قابل لغو است.',
                ]);
            }

            DB::table('loyalty_campaigns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $campaignId)
                ->where('status', 'active')
                ->update(['status' => 'cancelled', 'updated_at' => now()]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'loyalty.campaign.cancelled',
                'loyalty_campaign',
                $campaignId,
            );
        });
    }

    public function awardCampaign(int $campaignId): void
    {
        $campaign = DB::table('loyalty_campaigns')->where('id', $campaignId)->first();
        if (! $campaign || $campaign->status !== 'active') {
            return;
        }

        $tenant = Tenant::query()->find((int) $campaign->tenant_id);
        if (! $tenant) {
            DB::table('loyalty_campaigns')
                ->where('id', $campaignId)
                ->where('status', 'active')
                ->update(['status' => 'failed', 'updated_at' => now()]);

            return;
        }

        // Workspace is protected by TenantScope; establish the verified tenant
        // before resolving it, and always clear the context for long-lived workers.
        $previousTenant = $this->currentTenant->get();
        $this->currentTenant->set($tenant);

        try {
            $workspace = Workspace::query()
                ->where('tenant_id', (int) $campaign->tenant_id)
                ->whereKey((int) $campaign->workspace_id)
                ->first();

            if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                DB::table('loyalty_campaigns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', (int) $campaign->workspace_id)
                    ->where('id', $campaignId)
                    ->where('status', 'active')
                    ->update(['status' => 'failed', 'updated_at' => now()]);

                return;
            }

            if ($campaign->starts_at !== null && now()->lessThan($campaign->starts_at)) {
                return;
            }

            if ($campaign->ends_at !== null && now()->greaterThanOrEqualTo($campaign->ends_at)) {
                DB::table('loyalty_campaigns')
                    ->where('id', $campaignId)
                    ->where('status', 'active')
                    ->update(['status' => 'expired', 'updated_at' => now()]);

                return;
            }

            $program = DB::table('loyalty_programs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first();

            if (! $program || ! $program->is_active) {
                DB::table('loyalty_campaigns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $campaignId)
                    ->where('status', 'active')
                    ->update(['status' => 'failed', 'updated_at' => now()]);

                $this->audit($tenant->getKey(), $workspace->getKey(), null, 'loyalty.campaign.failed', 'loyalty_campaign', $campaignId, [
                    'reason' => 'loyalty_program_inactive',
                ]);

                return;
            }

            $expiryDays = $program->points_expire_days;
            $audienceFilters = is_array($campaign->audience_filters)
                ? $campaign->audience_filters
                : (json_decode((string) $campaign->audience_filters, true) ?: []);
            $tierIds = array_values(array_unique(array_filter(
                array_map('intval', $audienceFilters['tier_ids'] ?? []),
                static fn (int $id): bool => $id > 0,
            )));
            $minimumSpend = filled($audienceFilters['minimum_lifetime_spend'] ?? null)
                ? (string) $audienceFilters['minimum_lifetime_spend']
                : null;
            $minimumPoints = isset($audienceFilters['minimum_points_balance'])
                ? (int) $audienceFilters['minimum_points_balance']
                : null;

            $membersQuery = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active');

            if ($tierIds !== []) {
                $membersQuery->whereIn('tier_id', $tierIds);
            }
            if ($minimumSpend !== null) {
                $membersQuery->where('lifetime_spend', '>=', $minimumSpend);
            }
            if ($minimumPoints !== null) {
                $membersQuery->where('points_balance', '>=', $minimumPoints);
            }

            $membersQuery->orderBy('id')
                ->chunkById(100, function ($memberships) use ($tenant, $workspace, $campaign, $expiryDays, $tierIds, $minimumSpend, $minimumPoints) {
                    $shouldStop = DB::table('loyalty_campaigns')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $campaign->id)
                        ->where('status', 'active')
                        ->exists() === false;

                    if ($shouldStop) {
                        return false;
                    }

                    foreach ($memberships as $membership) {
                        try {
                            DB::transaction(function () use ($tenant, $workspace, $campaign, $expiryDays, $membership, $tierIds, $minimumSpend, $minimumPoints, &$shouldStop): void {
                                // Serialize the award against subscription downgrade as well
                                // as campaign cancellation. A downgrade must win or wait for
                                // this member's atomic award, never race it.
                                $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

                                // Serialize each award against cancellation. Once the cancel
                                // transaction commits, no later member in this run can receive points.
                                $campaignState = DB::table('loyalty_campaigns')
                                    ->where('tenant_id', $tenant->getKey())
                                    ->where('workspace_id', $workspace->getKey())
                                    ->where('id', $campaign->id)
                                    ->lockForUpdate()
                                    ->first();

                                if (! $campaignState || $campaignState->status !== 'active') {
                                    $shouldStop = true;

                                    return;
                                }

                                $locked = DB::table('loyalty_memberships')
                                    ->where('tenant_id', $tenant->getKey())
                                    ->where('workspace_id', $workspace->getKey())
                                    ->where('id', $membership->id)
                                    ->lockForUpdate()
                                    ->first();

                                if (! $locked || $locked->status !== 'active') {
                                    return;
                                }

                                // Re-check the audience while holding the membership lock;
                                // balances, spend and tier may have changed after the chunk query.
                                if ($tierIds !== [] && ! in_array((int) $locked->tier_id, $tierIds, true)) {
                                    return;
                                }
                                if ($minimumSpend !== null
                                    && Decimal::compare((string) $locked->lifetime_spend, $minimumSpend) < 0) {
                                    return;
                                }
                                if ($minimumPoints !== null && (int) $locked->points_balance < $minimumPoints) {
                                    return;
                                }
                                if ($campaignState->ends_at !== null && now()->greaterThanOrEqualTo($campaignState->ends_at)) {
                                    return;
                                }

                                $key = 'campaign:'.$campaign->id.':membership:'.$locked->id;
                                if (DB::table('loyalty_points_ledger')
                                    ->where('tenant_id', $tenant->getKey())
                                    ->where('workspace_id', $workspace->getKey())
                                    ->where('idempotency_key', $key)
                                    ->exists()) {
                                    return;
                                }

                                $expiry = $expiryDays
                                    ? now()->addDays((int) $expiryDays)->toDateTimeString()
                                    : null;

                                $memberState = (object) [
                                    'id' => $locked->id,
                                    'points_balance' => (int) $locked->points_balance,
                                    'lifetime_points_earned' => (int) $locked->lifetime_points_earned,
                                    'lifetime_spend' => (string) $locked->lifetime_spend,
                                ];

                                DB::table('loyalty_memberships')
                                    ->where('tenant_id', $tenant->getKey())
                                    ->where('workspace_id', $workspace->getKey())
                                    ->where('id', $locked->id)
                                    ->update([
                                        'lifetime_points_earned' => (int) $locked->lifetime_points_earned + (int) $campaign->bonus_points,
                                        'updated_at' => now(),
                                    ]);

                                $ledgerEntryId = $this->appendLedger(
                                    $tenant,
                                    $workspace,
                                    $memberState,
                                    'campaign_bonus',
                                    (int) $campaign->bonus_points,
                                    'campaign',
                                    (int) $campaign->id,
                                    $key,
                                    null,
                                    null,
                                    $expiry,
                                    ['campaign_name' => $campaign->name],
                                );

                                $notificationPayload = [
                                    'membership_id' => (int) $locked->id,
                                    'member_number' => (string) $locked->member_number,
                                    'campaign_id' => (int) $campaign->id,
                                    'campaign_name' => (string) $campaign->name,
                                    'points_earned' => (int) $campaign->bonus_points,
                                    'points_balance' => (int) $memberState->points_balance,
                                    'ledger_entry_id' => $ledgerEntryId,
                                    'occurred_at' => now()->toIso8601String(),
                                ];

                                app(WebhookService::class)->queueEvent(
                                    (int) $workspace->getKey(),
                                    null,
                                    'loyalty.points.earned',
                                    $ledgerEntryId,
                                    $notificationPayload,
                                    true,
                                );

                                app(SmsService::class)->queueEvent(
                                    (int) $workspace->getKey(),
                                    (int) $locked->party_id,
                                    null,
                                    'loyalty.points.earned',
                                    $ledgerEntryId,
                                    [
                                        'member_number' => (string) $locked->member_number,
                                        'campaign_name' => (string) $campaign->name,
                                        'points_earned' => (int) $campaign->bonus_points,
                                        'points_balance' => (int) $memberState->points_balance,
                                    ],
                                    true,
                                );

                                $this->refreshTier($tenant, $workspace, $memberState);
                            });
                        } catch (AuthorizationException) {
                            // The Workspace may have moved outside the active plan's
                            // writable quota while this campaign was queued. Stop cleanly
                            // and preserve any already-appended member ledger entries.
                            $shouldStop = true;
                            $failed = DB::table('loyalty_campaigns')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $campaign->id)
                                ->where('status', 'active')
                                ->update(['status' => 'failed', 'updated_at' => now()]);

                            if ($failed > 0) {
                                $this->audit(
                                    $tenant->getKey(),
                                    $workspace->getKey(),
                                    null,
                                    'loyalty.campaign.failed',
                                    'loyalty_campaign',
                                    (int) $campaign->id,
                                    ['reason' => 'workspace_quota_exceeded'],
                                );
                            }
                        }

                        if ($shouldStop) {
                            return false;
                        }
                    }

                    return true;
                });

            $finishedStatus = $campaign->ends_at !== null && now()->greaterThanOrEqualTo($campaign->ends_at)
                ? 'expired'
                : 'completed';

            $finished = DB::table('loyalty_campaigns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $campaignId)
                ->where('status', 'active')
                ->update(['status' => $finishedStatus, 'updated_at' => now()]);

            if ($finished > 0) {
                $this->audit(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    null,
                    $finishedStatus === 'expired' ? 'loyalty.campaign.expired' : 'loyalty.campaign.completed',
                    'loyalty_campaign',
                    $campaignId,
                );
            }
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }

    public function memberDetails(int $workspaceId, int $membershipId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $member = DB::table('loyalty_memberships')
            ->join('operations_parties', function ($join): void {
                $join->on('operations_parties.id', '=', 'loyalty_memberships.party_id')
                    ->on('operations_parties.tenant_id', '=', 'loyalty_memberships.tenant_id')
                    ->on('operations_parties.workspace_id', '=', 'loyalty_memberships.workspace_id');
            })
            ->leftJoin('loyalty_tiers', function ($join): void {
                $join->on('loyalty_tiers.id', '=', 'loyalty_memberships.tier_id')
                    ->on('loyalty_tiers.tenant_id', '=', 'loyalty_memberships.tenant_id')
                    ->on('loyalty_tiers.workspace_id', '=', 'loyalty_memberships.workspace_id');
            })
            ->where('loyalty_memberships.tenant_id', $tenant->getKey())
            ->where('loyalty_memberships.workspace_id', $workspace->getKey())
            ->where('loyalty_memberships.id', $membershipId)
            ->select('loyalty_memberships.*', 'operations_parties.name', 'operations_parties.phone', 'operations_parties.email', 'loyalty_tiers.name as tier_name')
            ->first();

        abort_unless($member, 404);

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'member' => $member,
            'ledger' => DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('membership_id', $membershipId)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString(),
            'redemptions' => DB::table('loyalty_redemptions')
                ->leftJoin('loyalty_rewards', function ($join): void {
                    $join->on('loyalty_rewards.id', '=', 'loyalty_redemptions.reward_id')
                        ->on('loyalty_rewards.tenant_id', '=', 'loyalty_redemptions.tenant_id')
                        ->on('loyalty_rewards.workspace_id', '=', 'loyalty_redemptions.workspace_id');
                })
                ->where('loyalty_redemptions.tenant_id', $tenant->getKey())
                ->where('loyalty_redemptions.workspace_id', $workspace->getKey())
                ->where('loyalty_redemptions.membership_id', $membershipId)
                ->orderByDesc('loyalty_redemptions.redeemed_at')
                ->limit(100)
                ->get(['loyalty_redemptions.*', 'loyalty_rewards.name as reward_name']),
        ];
    }

    public function expireDuePoints(): int
    {
        $dueMemberships = DB::table('loyalty_points_ledger')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->where('points_delta', '>', 0)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('loyalty_points_ledger as prior_expiry')
                    ->whereColumn('prior_expiry.tenant_id', 'loyalty_points_ledger.tenant_id')
                    ->whereColumn('prior_expiry.workspace_id', 'loyalty_points_ledger.workspace_id')
                    ->whereColumn('prior_expiry.membership_id', 'loyalty_points_ledger.membership_id')
                    ->whereColumn('prior_expiry.reverses_entry_id', 'loyalty_points_ledger.id')
                    ->where('prior_expiry.entry_type', 'expiry');
            })
            ->select(['tenant_id', 'workspace_id', 'membership_id'])
            ->distinct()
            ->orderBy('tenant_id')
            ->orderBy('workspace_id')
            ->orderBy('membership_id')
            ->cursor();

        $expiredCount = 0;
        foreach ($dueMemberships as $scope) {
            $tenant = Tenant::query()->find((int) $scope->tenant_id);
            if (! $tenant) {
                continue;
            }

            $this->currentTenant->set($tenant);

            try {
                $workspace = Workspace::query()
                    ->where('tenant_id', (int) $scope->tenant_id)
                    ->whereKey((int) $scope->workspace_id)
                    ->first();

                if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                    continue;
                }

                $expiredCount += DB::transaction(function () use ($tenant, $workspace, $scope): int {
                    $membership = DB::table('loyalty_memberships')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $scope->membership_id)
                        ->lockForUpdate()
                        ->first();

                    if (! $membership) {
                        return 0;
                    }

                    $ledger = DB::table('loyalty_points_ledger')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('membership_id', $membership->id)
                        ->orderBy('occurred_at')
                        ->orderBy('id')
                        ->get(['id', 'points_delta', 'entry_type', 'source_type', 'source_id', 'reverses_entry_id', 'expires_at']);

                    $lots = [];
                    $debt = 0;

                    foreach ($ledger as $entry) {
                        $delta = (int) $entry->points_delta;
                        if ($delta > 0) {
                            $available = $delta;
                            if ($debt > 0) {
                                $settled = min($debt, $available);
                                $debt -= $settled;
                                $available -= $settled;
                            }

                            if ($available > 0) {
                                $lots[(int) $entry->id] = [
                                    'remaining' => $available,
                                    'expires_at' => $entry->expires_at,
                                    'source_type' => $entry->source_type,
                                    'source_id' => $entry->source_id,
                                ];
                            }

                            continue;
                        }

                        if ($delta === 0) {
                            continue;
                        }

                        $remaining = abs($delta);
                        $targetId = in_array($entry->entry_type, ['expiry', 'return_reversal'], true)
                            ? (int) ($entry->reverses_entry_id ?? 0)
                            : 0;

                        if ($targetId > 0) {
                            $available = (int) ($lots[$targetId]['remaining'] ?? 0);
                            $used = min($available, $remaining);
                            if ($used > 0) {
                                $lots[$targetId]['remaining'] -= $used;
                                $remaining -= $used;
                            }
                            $debt += $remaining;

                            continue;
                        }

                        foreach ($lots as $lotId => $lot) {
                            if ($remaining < 1) {
                                break;
                            }

                            $used = min((int) $lot['remaining'], $remaining);
                            $lots[$lotId]['remaining'] -= $used;
                            $remaining -= $used;
                        }
                        $debt += $remaining;
                    }

                    $expired = 0;
                    foreach ($lots as $earnedId => $lot) {
                        if ((int) $lot['remaining'] < 1
                            || $lot['expires_at'] === null
                            || now()->lessThanOrEqualTo($lot['expires_at'])) {
                            continue;
                        }

                        $amount = (int) $lot['remaining'];
                        $memberState = (object) [
                            'id' => $membership->id,
                            'points_balance' => (int) $membership->points_balance,
                        ];

                        $this->appendLedger(
                            $tenant,
                            $workspace,
                            $memberState,
                            'expiry',
                            -$amount,
                            (string) $lot['source_type'],
                            $lot['source_id'] === null ? null : (int) $lot['source_id'],
                            'expiry:'.$earnedId,
                            null,
                            (int) $earnedId,
                            null,
                            ['earned_entry_id' => (int) $earnedId, 'expired_points' => $amount],
                        );

                        $membership->points_balance = (int) $membership->points_balance - $amount;
                        $expired++;
                    }

                    if ($expired > 0) {
                        $expiredPoints = abs((int) DB::table('loyalty_points_ledger')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('membership_id', $membership->id)
                            ->where('entry_type', 'expiry')
                            ->whereDate('occurred_at', now()->toDateString())
                            ->sum('points_delta'));
                        $this->audit(
                            $tenant->getKey(),
                            $workspace->getKey(),
                            null,
                            'loyalty.points.expired',
                            'loyalty_membership',
                            (int) $membership->id,
                            ['expired_lots' => $expired, 'expired_points' => $expiredPoints],
                        );

                        $memberState = (object) [
                            'id' => $membership->id,
                            'points_balance' => (int) $membership->points_balance,
                            'lifetime_spend' => (string) $membership->lifetime_spend,
                        ];
                        $this->refreshTier($tenant, $workspace, $memberState);
                    }

                    return $expired;
                });
            } finally {
                $this->currentTenant->set(null);
            }
        }

        return $expiredCount;
    }

    public function reverseForSaleReturn(int $workspaceId, int $saleOrderId, int $returnId, string $returnAmount, User $actor, bool $trustedOperation = false): void
    {
        DB::transaction(function () use ($workspaceId, $saleOrderId, $returnId, $returnAmount, $actor, $trustedOperation): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $trustedOperation);
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order || ! $order->party_id) {
                return;
            }

            $membership = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('party_id', $order->party_id)
                ->lockForUpdate()
                ->first();

            if (! $membership) {
                return;
            }

            $prior = DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('return_id', $returnId)
                ->first();

            if ($prior) {
                return;
            }

            $grossTotal = Decimal::add(
                (string) $order->total_amount,
                (string) ($order->loyalty_discount_amount ?? '0.0000'),
            );
            $priorReturnedAmount = (string) DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->sum('returned_amount');

            $remainingSaleAmount = Decimal::compare($grossTotal, $priorReturnedAmount) > 0
                ? Decimal::subtract($grossTotal, $priorReturnedAmount)
                : '0.0000';

            if (Decimal::compare($returnAmount, '0.0000') <= 0
                || Decimal::compare($returnAmount, $remainingSaleAmount) > 0) {
                throw ValidationException::withMessages(['return_amount' => 'مبلغ مرجوعی از مبلغ باقی‌مانده فروش بیشتر یا نامعتبر است.']);
            }

            $totalReturned = Decimal::add($priorReturnedAmount, $returnAmount);
            $itemsRemain = DB::table('operations_sales_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->whereColumn('returned_quantity', '<', 'quantity')
                ->exists();
            $fullyReturned = ! $itemsRemain;

            $earned = DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('membership_id', $membership->id)
                ->where('entry_type', 'earned')
                ->where('source_type', 'sale')
                ->where('source_id', $saleOrderId)
                ->first();

            $pointsReversed = 0;
            if ($earned) {
                $previousReversed = abs((int) DB::table('loyalty_points_ledger')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reverses_entry_id', $earned->id)
                    ->where('entry_type', 'return_reversal')
                    ->sum('points_delta'));
                $previousExpired = abs((int) DB::table('loyalty_points_ledger')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reverses_entry_id', $earned->id)
                    ->where('entry_type', 'expiry')
                    ->sum('points_delta'));

                $remainingEarned = max(0, (int) $earned->points_delta - $previousReversed - $previousExpired);
                $targetReversal = $fullyReturned
                    ? max(0, (int) $earned->points_delta - $previousExpired)
                    : $this->boundedPoints($this->divideIntegerStrings(
                        $this->multiplyIntegerString($this->scaledAmount($totalReturned), (int) $earned->points_delta),
                        $this->scaledAmount($grossTotal),
                    ));

                $pointsReversed = min($remainingEarned, max(0, $targetReversal - $previousReversed));
                if ($pointsReversed > 0) {
                    $this->appendLedger(
                        $tenant,
                        $workspace,
                        $membership,
                        'return_reversal',
                        -$pointsReversed,
                        'sale',
                        $saleOrderId,
                        'return-reversal:'.$returnId,
                        $actor->getKey(),
                        (int) $earned->id,
                        null,
                        ['return_id' => $returnId, 'returned_amount' => $returnAmount],
                    );
                }
            }

            $redemption = DB::table('loyalty_redemptions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->first();

            $pointsRestored = 0;
            $priorRestored = (int) DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->sum('points_restored');

            if ($redemption) {
                $targetRestore = $fullyReturned
                    ? (int) $redemption->points_cost
                    : $this->boundedPoints($this->divideIntegerStrings(
                        $this->multiplyIntegerString($this->scaledAmount($totalReturned), (int) $redemption->points_cost),
                        $this->scaledAmount($grossTotal),
                    ));
                $pointsRestored = min(
                    max(0, (int) $redemption->points_cost - $priorRestored),
                    max(0, $targetRestore - $priorRestored),
                );

                if ($pointsRestored > 0) {
                    $this->appendLedger(
                        $tenant,
                        $workspace,
                        $membership,
                        'return_restore',
                        $pointsRestored,
                        'sale_return',
                        $returnId,
                        'return-redemption-restore:'.$returnId,
                        $actor->getKey(),
                        null,
                        null,
                        ['sale_order_id' => $saleOrderId, 'redemption_id' => $redemption->id],
                    );
                }
            }

            $netSpendTarget = $fullyReturned
                ? (string) $order->total_amount
                : $this->proportionalAmount($totalReturned, $grossTotal, (string) $order->total_amount);
            $previousNetSpend = (string) DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->sum('net_spend_reduced');

            $netSpendReduction = Decimal::compare($netSpendTarget, $previousNetSpend) > 0
                ? Decimal::subtract($netSpendTarget, $previousNetSpend)
                : '0.0000';

            $lifetimeSpend = Decimal::compare((string) $membership->lifetime_spend, $netSpendReduction) >= 0
                ? Decimal::subtract((string) $membership->lifetime_spend, $netSpendReduction)
                : '0.0000';

            DB::table('loyalty_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $membership->id)
                ->update([
                    'lifetime_spend' => $lifetimeSpend,
                    'lifetime_points_redeemed' => max(0, (int) $membership->lifetime_points_redeemed - $pointsRestored),
                    'updated_at' => now(),
                ]);
            $membership->lifetime_spend = $lifetimeSpend;
            $membership->lifetime_points_redeemed = max(0, (int) $membership->lifetime_points_redeemed - $pointsRestored);

            DB::table('loyalty_return_adjustments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'membership_id' => $membership->id,
                'sale_order_id' => $saleOrderId,
                'return_id' => $returnId,
                'returned_amount' => $returnAmount,
                'net_spend_reduced' => $netSpendReduction,
                'points_reversed' => $pointsReversed,
                'points_restored' => $pointsRestored,
                'created_by' => $actor->getKey(),
                'adjusted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->refreshTier($tenant, $workspace, $membership);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.return.adjusted', 'loyalty_membership', (int) $membership->id, [
                'sale_order_id' => $saleOrderId,
                'return_id' => $returnId,
                'points_reversed' => $pointsReversed,
                'points_restored' => $pointsRestored,
                'net_spend_reduced' => $netSpendReduction,
            ]);
            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'loyalty.return.adjusted',
                $returnId,
                [
                    'membership_id' => (int) $membership->id,
                    'member_number' => (string) $membership->member_number,
                    'sale_id' => $saleOrderId,
                    'return_id' => $returnId,
                    'returned_amount' => (string) $returnAmount,
                    'points_reversed' => $pointsReversed,
                    'points_restored' => $pointsRestored,
                    'points_balance' => (int) $membership->points_balance,
                    'occurred_at' => now()->toIso8601String(),
                ],
                $trustedOperation,
            );

            app(SmsService::class)->queueEvent(
                $workspaceId,
                (int) $membership->party_id,
                $actor,
                'loyalty.return.adjusted',
                $returnId,
                [
                    'member_number' => (string) $membership->member_number,
                    'return_id' => $returnId,
                    'points_reversed' => $pointsReversed,
                    'points_restored' => $pointsRestored,
                    'points_balance' => (int) $membership->points_balance,
                ],
                $trustedOperation,
            );
        });
    }
}
