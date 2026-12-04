<?php

namespace App\Services\Loyalty;

use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoyaltyService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
    ) {}

    private function context(int $workspaceId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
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
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $this->permissions->assert(
            (string) $membership->role,
            $write ? 'operations.manage' : 'operations.view',
            (int) $workspace->getKey(),
        );

        return [$tenant, $workspace];
    }

    private function audit(int $tenantId, int $workspaceId, int $actorId, string $event, string $subject, int $subjectId, array $metadata = []): void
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
    ): void {
        $next = (int) $membership->points_balance + $delta;

        DB::table('loyalty_points_ledger')->insert([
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
                    DB::table('loyalty_memberships')->where('id', $existing->id)->update(['status' => 'active', 'updated_at' => now()]);
                    $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.membership.reactivated', 'loyalty_membership', (int) $existing->id);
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
            app(SmsService::class)->queueEvent(
                $workspaceId,
                $partyId,
                $actor,
                'loyalty.member.enrolled',
                $id,
                ['member_number' => (string) DB::table('loyalty_memberships')->where('id', $id)->value('member_number')],
            );

            return $id;
        });
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey());

        $program = $scope(DB::table('loyalty_programs'))->first();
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
            'members' => $members,
            'summary' => [
                'members' => $scope(DB::table('loyalty_memberships'))->where('status', 'active')->count(),
                'pointsEarned' => (int) $scope(DB::table('loyalty_points_ledger'))->where('points_delta', '>', 0)->sum('points_delta'),
                'pointsSpent' => (int) abs((int) $scope(DB::table('loyalty_points_ledger'))->whereIn('entry_type', ['redemption', 'expiry', 'return_reversal'])->sum('points_delta')),
            ],
        ];
    }

    public function awardForPostedSale(int $workspaceId, int $saleOrderId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $saleOrderId, $actor): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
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
        });
    }

    public function redeemForSale(int $workspaceId, int $saleOrderId, User $actor, int $points, string $idempotencyKey): string
    {
        if ($points < 1) {
            return '0.0000';
        }

        return DB::transaction(function () use ($workspaceId, $saleOrderId, $actor, $points, $idempotencyKey): string {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order || $order->status !== 'draft' || ! $order->party_id) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برای این سفارش امکان مصرف امتیاز وجود ندارد.']);
            }

            if (DB::table('loyalty_redemptions')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('sale_order_id', $saleOrderId)->exists()) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برای این سفارش قبلاً امتیاز مصرف شده است.']);
            }

            $program = DB::table('loyalty_programs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('is_active', true)->first();
            $membership = DB::table('loyalty_memberships')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('party_id', $order->party_id)->where('status', 'active')->lockForUpdate()->first();

            if (! $program || ! $membership || Decimal::compare((string) $program->point_value_amount, '0.0000') <= 0) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'برنامه فعال یا عضویت دارای ارزش مصرف امتیاز وجود ندارد.']);
            }

            if ($points > (int) $membership->points_balance) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'موجودی امتیاز مشتری کافی نیست.']);
            }

            $discount = Decimal::multiply((string) $points, (string) $program->point_value_amount);
            if (Decimal::compare($discount, (string) $order->total_amount) > 0) {
                throw ValidationException::withMessages(['loyalty_points_redeemed' => 'ارزش امتیاز از مبلغ سفارش بیشتر است.']);
            }

            $redemptionId = DB::table('loyalty_redemptions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'membership_id' => $membership->id,
                'sale_order_id' => $saleOrderId,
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
            ]);

            DB::table('loyalty_memberships')->where('id', $membership->id)->update([
                'lifetime_points_redeemed' => (int) $membership->lifetime_points_redeemed + $points,
                'updated_at' => now(),
            ]);

            DB::table('operations_sales_orders')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('id', $saleOrderId)->update([
                'total_amount' => Decimal::subtract((string) $order->total_amount, $discount),
                'loyalty_points_redeemed' => $points,
                'loyalty_discount_amount' => $discount,
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'loyalty.points.redeemed', 'loyalty_redemption', $redemptionId, ['sale_order_id' => $saleOrderId, 'points' => $points, 'discount_amount' => $discount]);

            return $discount;
        });
    }

    public function reverseForSaleReturn(int $workspaceId, int $saleOrderId, int $returnId, string $returnAmount, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $saleOrderId, $returnId, $returnAmount, $actor): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $order = DB::table('operations_sales_orders')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('id', $saleOrderId)->lockForUpdate()->first();

            if (! $order || ! $order->party_id) {
                return;
            }

            $membership = DB::table('loyalty_memberships')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('party_id', $order->party_id)->lockForUpdate()->first();

            if (! $membership) {
                return;
            }

            $earned = DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('membership_id', $membership->id)
                ->where('entry_type', 'earned')
                ->where('source_type', 'sale')
                ->where('source_id', $saleOrderId)
                ->first();

            if ($earned && ! DB::table('loyalty_points_ledger')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('idempotency_key', 'return-reversal:'.$returnId)->exists()) {
                $fullyReturned = ! DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $saleOrderId)
                    ->whereColumn('returned_quantity', '<', 'quantity')
                    ->exists();

                $previous = abs((int) DB::table('loyalty_points_ledger')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('membership_id', $membership->id)
                    ->where('entry_type', 'return_reversal')
                    ->where('source_type', 'sale')
                    ->where('source_id', $saleOrderId)
                    ->sum('points_delta'));

                $remaining = max(0, (int) $earned->points_delta - $previous);
                $proportional = $fullyReturned
                    ? $remaining
                    : $this->boundedPoints($this->divideIntegerStrings(
                        $this->multiplyIntegerString($this->scaledAmount($returnAmount), $remaining),
                        $this->scaledAmount(Decimal::add((string) $order->total_amount, (string) ($order->loyalty_discount_amount ?? '0.0000'))),
                    ));
                $reversal = min($remaining, $proportional);

                if ($reversal > 0) {
                    $this->appendLedger($tenant, $workspace, $membership, 'return_reversal', -$reversal, 'sale', $saleOrderId, 'return-reversal:'.$returnId, $actor->getKey(), (int) $earned->id, null, ['return_id' => $returnId, 'returned_amount' => $returnAmount]);
                }
            }

            $redemption = DB::table('loyalty_redemptions')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('sale_order_id', $saleOrderId)->first();

            if ($redemption && ! DB::table('loyalty_points_ledger')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('idempotency_key', 'return-redemption-restore:'.$returnId)->exists()) {
                $restore = $this->boundedPoints($this->divideIntegerStrings(
                    $this->multiplyIntegerString($this->scaledAmount($returnAmount), (int) $redemption->points_cost),
                    $this->scaledAmount((string) $order->total_amount),
                ));
                $restore = min($restore, (int) $redemption->points_cost);

                if ($restore > 0) {
                    $this->appendLedger($tenant, $workspace, $membership, 'return_restore', $restore, 'sale_return', $returnId, 'return-redemption-restore:'.$returnId, $actor->getKey(), null, null, ['sale_order_id' => $saleOrderId]);
                }
            }

            $this->refreshTier($tenant, $workspace, $membership);
        });
    }
}
