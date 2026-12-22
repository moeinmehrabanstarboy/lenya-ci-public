<?php

namespace App\Services\Gaming;

use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class GamingCenterService
{
    private const BUSINESS_TYPES = [
        'gaming',
        'gaming_center',
        'game_net',
        'game-net',
        'گیم نت',
        'گیم‌نت',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
        private readonly RecordAuditEvent $auditEvents,
        private readonly EnsureDefaultFinancialCategories $defaultFinancialCategories,
        private readonly RecordFinancialTransaction $financialTransactions,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
        private readonly CreateFinancialAccount $createFinancialAccount,
        private readonly FinancialAccountAuthorization $financialAccountAuthorization,
    ) {}

    private function deviceTypeCodePrefix(string $deviceType): string
    {
        return match ($deviceType) {
            'pc' => 'PC',
            'console' => 'CON',
            'playstation' => 'PS',
            'billiard' => 'BIL',
            'simulator' => 'SIM',
            default => 'DEV-'.strtoupper(substr(hash('sha256', $deviceType), 0, 6)),
        };
    }

    private function context(int $workspaceId, int $branchId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $shouldLock = $write && DB::transactionLevel() > 0;
        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($write && DB::transactionLevel() > 0) {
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
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($shouldLock) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $tenantMembershipExists = $accountIsEnabled
            && $tenantMembershipQuery->first(['user_id']) !== null;

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $tenantMembershipExists ? $membershipQuery->first() : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای عملیات گیم‌نت لازم است.');
        }


        $organizationQuery = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', self::BUSINESS_TYPES)
            ->where('status', 'active');
        if ($shouldLock) {
            $organizationQuery->lockForUpdate();
        }
        $organization = $organizationQuery->first();

        abort_unless($organization, 404, 'Gaming center operations are not enabled for this workspace.');

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active');
        if ($shouldLock) {
            $branchQuery->lockForUpdate();
        }
        $branch = $branchQuery->first();

        abort_unless($branch, 404);

        $tenantMembershipExists = $accountIsEnabled
            && $tenantMembershipQuery->first(['user_id']) !== null;

        $anyBranchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $anyBranchMembershipQuery->lockForUpdate();
        }
        $hasAnyBranchMembership = $anyBranchMembershipQuery->first(['id']) !== null;

        $branchManagerQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active');
        if ($shouldLock) {
            $branchManagerQuery->lockForUpdate();
        }
        $hasBranchManagerAssignment = $branchManagerQuery->first(['id']) !== null;

        $workspaceWideRole = in_array($membership->role, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership
                && ! $hasBranchManagerAssignment
                && $this->permissions->allows($membership->role, 'gaming.view', (int) $workspace->getKey()));
        $branchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $branchMembershipQuery->lockForUpdate();
        }
        $branchMembership = $branchMembershipQuery->first();

        $organizationManagerQuery = DB::table('branch_memberships as branch_membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'branch_membership.branch_id')
                    ->on('branches.tenant_id', '=', 'branch_membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'branch_membership.workspace_id');
            })
            ->where('branch_membership.tenant_id', $tenant->getKey())
            ->where('branch_membership.workspace_id', $workspace->getKey())
            ->where('branch_membership.user_id', $actor->getKey())
            ->where('branch_membership.role', 'organization_manager')
            ->where('branch_membership.status', 'active')
            ->where('branches.organization_id', $organization->id);
        if ($shouldLock) {
            $organizationManagerQuery->lockForUpdate();
        }
        $organizationManager = $organizationManagerQuery->first() !== null;

        $workspaceCanManage = $this->permissions->allows($membership->role, 'gaming.manage', (int) $workspace->getKey());
        $branchCanManage = $organizationManager
            || ($branchMembership && $branchMembership->role === 'branch_manager');
        $canManage = $workspaceCanManage || $branchCanManage;

        if ($write) {
            if (! $canManage) {
                throw new AuthorizationException('مجوز مدیریت عملیات گیم‌نت در این شعبه را ندارید.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        } elseif (! $workspaceWideRole && ! $branchMembership && ! $organizationManager) {
            throw new AuthorizationException('برای مشاهده عملیات گیم‌نت این شعبه، عضویت شعبه‌ای فعال لازم است.');
        }

        return [$tenant, $workspace, $branch, $canManage];
    }

    /**
     * Resolve rounding rules without requiring the advanced finance migration.
     * When that migration is present, use the organization's explicit settings.
     *
     * @return array{precision: int, rounding_mode: string}
     */
    private function currencySettings(object $tenant, Workspace $workspace, string $currency): array
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency']);

        if (! $organization || strtoupper((string) $organization->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول باید با ارز مبنای سازمان یکسان باشد.',
            ]);
        }

        $precision = match (strtoupper($currency)) {
            'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'IRR', 'JPY', 'KMF', 'KRW', 'PYG',
            'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            'CLF', 'UYW' => 4,
            default => 2,
        };
        $roundingMode = 'half_up';

        if (Schema::hasColumn('organizations', 'currency_precision')) {
            $configured = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency_precision', 'rounding_mode']);

            if ($configured) {
                $precision = max(0, min(4, (int) $configured->currency_precision));
                $roundingMode = (string) ($configured->rounding_mode ?? 'half_up');
            }
        }

        if (! in_array($roundingMode, ['half_up', 'half_even', 'down', 'up'], true)) {
            throw ValidationException::withMessages([
                'rounding_mode' => 'سیاست گردکردن ارز سازمان معتبر نیست.',
            ]);
        }

        return ['precision' => $precision, 'rounding_mode' => $roundingMode];
    }

    private function incrementIntegerString(string $value): string
    {
        $digits = str_split($value);
        for ($index = count($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '9') {
                $digits[$index] = (string) ((int) $digits[$index] + 1);

                return implode('', $digits);
            }
            $digits[$index] = '0';
        }

        return '1'.implode('', $digits);
    }

    private function normalizeCurrencyAmount(string $amount, array $settings): string
    {
        if (! preg_match('/^(-?)(0|[1-9][0-9]{0,15})(?:\\.([0-9]{1,4}))?$/', trim($amount), $matches)) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ باید عدد دقیق و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        $negative = ($matches[1] ?? '') === '-';
        $whole = $matches[2];
        $fraction = str_pad($matches[3] ?? '', 4, '0');
        $precision = $settings['precision'];
        $kept = substr($fraction, 0, $precision);
        $discarded = substr($fraction, $precision);
        $lastKept = $precision > 0 ? (int) substr($kept, -1) : (int) substr($whole, -1);
        $hasRemainder = trim($discarded, '0') !== '';
        $firstDiscarded = $discarded === '' ? 0 : (int) $discarded[0];
        $discardedTailNonZero = $discarded !== '' && trim(substr($discarded, 1), '0') !== '';

        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($discardedTailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        $base = $whole.'.'.str_pad($kept, $precision, '0').str_repeat('0', 4 - $precision);
        if ($increment) {
            $step = match ($precision) {
                0 => '1.0000',
                1 => '0.1000',
                2 => '0.0100',
                3 => '0.0010',
                default => '0.0001',
            };
            $base = Decimal::add($base, $step);
        }

        return $negative && Decimal::compare($base, '0.0000') !== 0 ? '-'.$base : $base;
    }

    private function multiplyCurrencyAmounts(string $left, string $right, array $settings): string
    {
        foreach ([$left, $right] as $input) {
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $input)) {
                throw ValidationException::withMessages(['amount' => 'مبلغ واردشده معتبر نیست.']);
            }
        }

        [$leftWhole, $leftFraction] = array_pad(explode('.', $left, 2), 2, '');
        [$rightWhole, $rightFraction] = array_pad(explode('.', $right, 2), 2, '');
        $leftDigits = ltrim($leftWhole.str_pad($leftFraction, 4, '0'), '0') ?: '0';
        $rightDigits = ltrim($rightWhole.str_pad($rightFraction, 4, '0'), '0') ?: '0';

        if ($leftDigits === '0' || $rightDigits === '0') {
            return '0.0000';
        }

        $leftParts = str_split($leftDigits);
        $rightParts = str_split($rightDigits);
        $product = array_fill(0, count($leftParts) + count($rightParts), 0);

        for ($i = count($leftParts) - 1; $i >= 0; $i--) {
            for ($j = count($rightParts) - 1; $j >= 0; $j--) {
                $product[$i + $j + 1] += (int) $leftParts[$i] * (int) $rightParts[$j];
            }
        }

        for ($i = count($product) - 1; $i > 0; $i--) {
            $product[$i - 1] += intdiv($product[$i], 10);
            $product[$i] %= 10;
        }

        $digits = ltrim(implode('', $product), '0') ?: '0';
        $precision = $settings['precision'];
        $discardedDigits = 8 - $precision;
        $quotient = strlen($digits) > $discardedDigits
            ? substr($digits, 0, -$discardedDigits)
            : '0';
        $remainder = str_pad(
            strlen($digits) > $discardedDigits ? substr($digits, -$discardedDigits) : $digits,
            $discardedDigits,
            '0',
            STR_PAD_LEFT,
        );

        $firstDiscarded = (int) $remainder[0];
        $tailNonZero = trim(substr($remainder, 1), '0') !== '';
        $lastKept = (int) substr($quotient, -1);
        $hasRemainder = trim($remainder, '0') !== '';
        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($tailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        if ($increment) {
            $quotient = $this->incrementIntegerString($quotient);
        }

        $scaled = str_pad(
            $quotient.str_repeat('0', 4 - $precision),
            5,
            '0',
            STR_PAD_LEFT,
        );

        if (strlen($scaled) > 20) {
            throw new \InvalidArgumentException('Gaming amount exceeds DECIMAL(20,4) range.');
        }

        return substr($scaled, 0, -4).'.'.substr($scaled, -4);
    }

    private function prorateCurrencyAmount(
        string $unitAmount,
        int $elapsedSeconds,
        int $unitSeconds,
        array $settings,
    ): string {
        if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $unitAmount)) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ تعرفه برای محاسبه زمان معتبر نیست.',
            ]);
        }

        if ($elapsedSeconds <= 0) {
            return '0.0000';
        }

        if ($unitSeconds < 1 || $unitSeconds > 86_400) {
            throw new \InvalidArgumentException('Gaming billing unit seconds are out of range.');
        }

        $precision = max(0, min(4, (int) $settings['precision']));
        $denominator = $unitSeconds * (int) (10 ** (4 - $precision));
        $elapsedAmount = Decimal::multiply($unitAmount, (string) $elapsedSeconds);
        [$whole, $fraction] = array_pad(explode('.', $elapsedAmount, 2), 2, '');
        $numerator = ltrim($whole.str_pad($fraction, 4, '0'), '0') ?: '0';

        $quotient = '';
        $remainder = 0;
        foreach (str_split($numerator) as $digit) {
            $current = ($remainder * 10) + (int) $digit;
            $quotient .= (string) intdiv($current, $denominator);
            $remainder = $current % $denominator;
        }

        $quotient = ltrim($quotient, '0') ?: '0';
        $twiceRemainder = $remainder * 2;
        $lastKeptDigit = (int) substr($quotient, -1);
        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $remainder > 0,
            'half_even' => $twiceRemainder > $denominator
                || ($twiceRemainder === $denominator && ($lastKeptDigit % 2) === 1),
            default => $twiceRemainder >= $denominator,
        };

        if ($increment) {
            $quotient = $this->incrementIntegerString($quotient);
        }

        $scaled = str_pad(
            $quotient.str_repeat('0', 4 - $precision),
            5,
            '0',
            STR_PAD_LEFT,
        );

        if (strlen($scaled) > 20) {
            throw new \InvalidArgumentException('Gaming amount exceeds DECIMAL(20,4) range.');
        }

        return substr($scaled, 0, -4).'.'.substr($scaled, -4);
    }

    public function createTariff(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);

            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $rateAmount = trim((string) $data['rate_amount']);
            $unitMinutes = (int) $data['billing_unit_minutes'];
            $minimumUnits = (int) $data['minimum_units'];
            $currency = strtoupper(trim((string) $data['currency']));
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));

            if ($name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $rateAmount)
                || ! preg_match('/[1-9]/', $rateAmount)
                || $unitMinutes < 1
                || $unitMinutes > 1440
                || $minimumUnits < 1
                || $minimumUnits > 1000
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || $currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff' => 'مشخصات تعرفه یا واحد پول با تنظیمات سازمان معتبر نیست.',
                ]);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace, $currency);
            $rateAmount = $this->normalizeCurrencyAmount($rateAmount, $currencySettings);
            if (Decimal::compare($rateAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'rate_amount' => 'مبلغ تعرفه پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'branch_id' => (int) $branch->id,
                'name' => $name,
                'device_type' => $deviceType,
                'rate_amount' => $rateAmount,
                'currency' => $currency,
                'billing_unit_minutes' => $unitMinutes,
                'minimum_units' => $minimumUnits,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('gaming_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تعرفه دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingEvent->subject_id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'branch:'.$branch->id,
                'gaming.tariff.'.$deviceType,
                'TAR-'.$this->deviceTypeCodePrefix($deviceType),
                'gaming_tariffs',
                'code',
                ['branch_id' => (int) $branch->id],
            );

            $duplicate = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'کد تعرفه در این شعبه تکراری است.',
                ]);
            }

            $id = (int) DB::table('gaming_tariffs')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'code' => $code,
                'name' => $name,
                'device_type' => $deviceType,
                'rate_amount' => $rateAmount,
                'currency' => $currency,
                'billing_unit_minutes' => $unitMinutes,
                'minimum_units' => $minimumUnits,
                'is_active' => true,
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                'tariff',
                $id,
                'created',
                null,
                1,
                $idempotencyKey,
                $payloadHash,
                $actor,
                [
                    'code' => $code,
                    'device_type' => $deviceType,
                    'currency' => $currency,
                    'billing_unit_minutes' => $unitMinutes,
                    'minimum_units' => $minimumUnits,
                ],
            );

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.tariff.created', $id, [
                'branch_id' => $branch->id,
                'device_type' => $deviceType,
                'currency' => $currency,
                'billing_unit_minutes' => $unitMinutes,
                'minimum_units' => $minimumUnits,
            ]);

            return $id;
        });
    }

    private function assertGamingConfigurationPermission(
        int $workspaceId,
        int $tenantId,
        int $branchId,
        User $actor,
    ): void {
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        $hasWorkspaceConfigurationPermission = $this->permissions->allows(
            $role,
            'gaming.configuration.manage',
            $workspaceId,
        );
        $hasScopedBranchManagement = DB::table('branch_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->where(function ($query) use ($branchId): void {
                $query->where('role', 'organization_manager')
                    ->orWhere(function ($branchQuery) use ($branchId): void {
                        $branchQuery->where('role', 'branch_manager')
                            ->where('branch_id', $branchId);
                    });
            })
            ->exists();

        if (! $hasWorkspaceConfigurationPermission && ! $hasScopedBranchManagement) {
            throw new AuthorizationException('برای تغییر تعرفه‌ها و تنظیمات گیم‌نت، مجوز مدیریت پیکربندی لازم است.');
        }
    }

    private function assertFinancePermission(int $workspaceId, int $tenantId, User $actor): void
    {
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows($role, 'finance.manage', $workspaceId)) {
            throw new AuthorizationException('برای تسویه نشست، مجوز مدیریت مالی فضای کاری لازم است.');
        }
    }

    private function assertGamingPaymentPermission(int $workspaceId, int $tenantId, User $actor): string
    {
        $role = (string) DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows($role, 'gaming.manage', $workspaceId)
            || ! $this->permissions->allows($role, 'gaming.payments.receive', $workspaceId)) {
            throw new AuthorizationException('برای دریافت وجه صورتحساب گیم‌نت، مجوز عملیات و دریافت وجه لازم است.');
        }

        return $role;
    }

    /**
     * Resolve a branch-local ledger account for a Gaming payment. The account
     * may be a workspace account or an alias of the person's canonical account
     * in their personal workspace.
     *
     * @return array{account_id:int}
     */
    private function resolveBusinessPaymentDestination(
        Workspace $workspace,
        int $branchId,
        User $actor,
        ?int $financialAccountId,
        string $currency,
    ): array {
        $tenant = $this->currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
        $localAccount = $financialAccountId === null
            ? null
            : FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('currency', $currency)
                ->where('is_active', true)
                ->whereKey($financialAccountId)
                ->where(function ($query) use ($branchId): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
                })
                ->lockForUpdate()
                ->first();

        if ($localAccount) {
            if ($localAccount->shared_account_id !== null) {
                $canonicalAccount = FinancialAccount::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $tenant->personalWorkspace()->value('id'))
                    ->where('currency', $currency)
                    ->whereKey((int) $localAccount->shared_account_id)
                    ->lockForUpdate()
                    ->first();

                if (! $canonicalAccount || ! $canonicalAccount->is_active) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب اصلی پیوندخورده غیرفعال است؛ پیش از ثبت پرداخت، آن را در امور مالی شخصی دوباره فعال کنید.',
                    ]);
                }
            }

            return ['account_id' => (int) $localAccount->getKey()];
        }

        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $personalMembershipRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $personalWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canManagePersonalAccounts = $personalMembershipRole !== null
            && $this->permissions->allows(
                (string) $personalMembershipRole,
                'finance.manage',
                (int) $personalWorkspace->getKey(),
            );

        if ($financialAccountId !== null) {
            if (! $canManagePersonalAccounts) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'دسترسی استفاده از حساب انتخاب‌شده در فضای شخصی را ندارید.',
                ]);
            }

            $this->financialAccountAuthorization->assertCanManage(
                $personalWorkspace,
                $tenant,
                $actor,
            );
            $sharedAccount = FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $personalWorkspace->getKey())
                ->where('is_active', true)
                ->whereKey($financialAccountId)
                ->lockForUpdate()
                ->first();

            if (! $sharedAccount || $sharedAccount->currency !== $currency) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب انتخاب‌شده فعال نیست یا ارز آن با صورتحساب یکسان نیست.',
                ]);
            }
        } elseif ($canManagePersonalAccounts) {
            $personalWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($personalWorkspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $sharedAccounts = FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $personalWorkspace->getKey())
                ->where('currency', $currency)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $activeSharedAccounts = $sharedAccounts->where('is_active', true)->values();

            if ($activeSharedAccounts->count() > 1) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای این ارز چند حساب شخصی فعال وجود دارد؛ حساب دریافت وجه را انتخاب کنید.',
                ]);
            }

            if ($activeSharedAccounts->isEmpty() && $sharedAccounts->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب شخصی این ارز غیرفعال است؛ آن را دوباره فعال کنید تا حساب تکراری ساخته نشود.',
                ]);
            }

            $sharedAccount = $activeSharedAccounts->first();
            if (! $sharedAccount) {
                $sharedAccount = $this->createFinancialAccount->execute(
                    $personalWorkspace,
                    $actor,
                    [
                        'name' => 'حساب بانکی مشترک',
                        'type' => 'bank',
                        'currency' => $currency,
                    ],
                );
            }
        } else {
            // A manager who is not authorized to manage the owner's personal
            // finance may still receive funds into a branch-owned account.
            $branchAccount = $this->createFinancialAccount->execute(
                $workspace,
                $actor,
                [
                    'name' => 'حساب دریافت وجه گیم‌نت',
                    'type' => 'bank',
                    'currency' => $currency,
                    'branch_id' => $branchId,
                ],
            );

            return ['account_id' => (int) $branchAccount->getKey()];
        }

        $this->financialAccountAuthorization->assertCanManage(
            $personalWorkspace,
            $tenant,
            $actor,
        );

        $existingAlias = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('shared_account_id', $sharedAccount->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if ($existingAlias) {
            return ['account_id' => (int) $existingAlias->getKey()];
        }

        $alias = $this->createFinancialAccount->execute(
            $workspace,
            $actor,
            [
                'name' => $sharedAccount->name,
                'type' => $sharedAccount->type,
                'currency' => $sharedAccount->currency,
                'institution_name' => $sharedAccount->institution_name,
                'reference_hint' => $sharedAccount->reference_hint,
                'branch_id' => $branchId,
                'shared_account_id' => $sharedAccount->getKey(),
            ],
        );

        return ['account_id' => (int) $alias->getKey()];
    }

    /**
     * Operators may use only the single configured branch cash account.
     * Session income is always classified as rent received on the server.
     *
     * @return array{account_id: int}
     */
    private function resolveOperatorPaymentDestination(
        Workspace $workspace,
        int $branchId,
        string $currency,
    ): array {
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $accounts = DB::table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id');

        if ($accounts->count() !== 1) {
            throw ValidationException::withMessages([
                'payment_configuration' => 'برای دریافت وجه اپراتور، مالک باید دقیقاً یک حساب فعال مختص این شعبه و ارز صورتحساب تنظیم کند.',
            ]);
        }

        return [
            'account_id' => (int) $accounts->first(),
        ];
    }

    private function resolveRentIncomeCategoryId(Workspace $workspace): int
    {
        $findCategory = static fn (): ?object => DB::table('financial_categories')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'income')
            ->where('name', 'اجاره دریافتی')
            ->first(['id', 'is_active', 'is_system', 'template_key']);

        $category = $findCategory();
        if (
            ! $category
            || ! (bool) $category->is_active
            || ! (bool) $category->is_system
            || $category->template_key !== 'income-rent'
        ) {
            $this->defaultFinancialCategories->execute($workspace);
            $category = $findCategory();
        }

        if (
            ! $category
            || ! (bool) $category->is_active
            || ! (bool) $category->is_system
            || $category->template_key !== 'income-rent'
        ) {
            throw ValidationException::withMessages([
                'payment_configuration' => 'دسته درآمد سیستمی فعال «اجاره دریافتی» در تنظیمات مالی این فضای کاری موجود نیست.',
            ]);
        }

        return (int) $category->id;
    }

    private function accessibleBranches(int $workspaceId, User $actor)
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', self::BUSINESS_TYPES)
            ->where('status', 'active')
            ->first();

        abort_unless($organization, 404);

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        $tenantMembershipExists = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $membership = $tenantMembershipExists
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای مشاهده شعب گیم‌نت لازم است.');
        }

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->get(['branch_id', 'role']);

        $workspaceWideRole = in_array($membership->role, ['owner', 'admin', 'manager'], true)
            || ($branchMemberships->isEmpty()
                && $this->permissions->allows($membership->role, 'gaming.view', (int) $workspace->getKey()));

        $organizationManager = DB::table('branch_memberships as branch_membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'branch_membership.branch_id')
                    ->on('branches.tenant_id', '=', 'branch_membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'branch_membership.workspace_id');
            })
            ->where('branch_membership.tenant_id', $tenant->getKey())
            ->where('branch_membership.workspace_id', $workspace->getKey())
            ->where('branch_membership.user_id', $actor->getKey())
            ->where('branch_membership.role', 'organization_manager')
            ->where('branch_membership.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        $query = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->id)
            ->where('status', 'active');

        if (! $workspaceWideRole && ! $organizationManager) {
            $allowedIds = $branchMemberships->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($allowedIds === []) {
                throw new AuthorizationException('عضویت فعال شعبه برای مشاهده عملیات گیم‌نت لازم است.');
            }

            $query->whereIn('id', $allowedIds);
        }

        return $query
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'is_main']);
    }

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $branch = $this->accessibleBranches($workspaceId, $actor)->first();

        if ($branch) {
            return (int) $branch->id;
        }

        $tenant = $this->currentTenant->require();
        $hasActiveWorkspaceBranch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->exists();

        // A missing accessible branch is not a setup case when active branches
        // exist but the current user has no access to them.
        abort_if($hasActiveWorkspaceBranch, 403);

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        abort_unless(
            $this->permissions->allows($workspaceRole, 'branches.view', $workspaceId),
            403,
        );

        return null;
    }

    public function pageData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch, $canManage] = $this->context($workspaceId, $branchId, $actor);
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManage = $canManage && $isWorkspaceWritable;
        $availableBranches = $this->accessibleBranches($workspaceId, $actor)
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'isMain' => (bool) $item->is_main,
                'isActive' => (int) $item->id === (int) $branch->id,
            ])
            ->values();

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canManageFinance = $this->permissions->allows($workspaceRole, 'finance.manage', (int) $workspace->getKey());
        $canViewFinance = $canManageFinance
            || $this->permissions->allows($workspaceRole, 'finance.view', (int) $workspace->getKey());
        $billingCurrencySettings = $canViewFinance
            ? $this->currencySettings($tenant, $workspace, $currency)
            : null;
        $canReceivePayments = $canManage
            && $this->permissions->allows($workspaceRole, 'gaming.payments.receive', (int) $workspace->getKey());
        $hasScopedBranchConfigurationAccess = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->where(function ($query) use ($branch): void {
                $query->where('role', 'organization_manager')
                    ->orWhere(function ($branchQuery) use ($branch): void {
                        $branchQuery->where('role', 'branch_manager')
                            ->where('branch_id', $branch->id);
                    });
            })
            ->exists();
        $canManageConfiguration = $canManage
            && ($this->permissions->allows($workspaceRole, 'gaming.configuration.manage', (int) $workspace->getKey())
                || $hasScopedBranchConfigurationAccess);
        $canViewReports = $this->permissions->allows($workspaceRole, 'reports.view', (int) $workspace->getKey());
        $canSettle = $canReceivePayments;
        $canReadSessionInvoices = $canViewFinance || $canReceivePayments;

        $stations = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->orderBy('code')
            ->get();

        $sessionColumns = [
            'id',
            'tenant_id',
            'workspace_id',
            'branch_id',
            'station_id',
            'reservation_id',
            'waitlist_entry_id',
            'status',
            'revision',
            'started_at',
            'ended_at',
            'duration_seconds',
            'tariff_id',
            ...($canViewFinance ? [
                'charge_amount',
                'currency_snapshot',
                'rate_snapshot',
                'billing_unit_minutes_snapshot',
                'minimum_units_snapshot',
                'time_package_minutes_snapshot',
                'time_package_price_snapshot',
            ] : []),
            'created_at',
            'updated_at',
        ];
        $recentSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get($sessionColumns);
        $activeSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('status', 'active')
            ->get($sessionColumns);
        $recentCompletedSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('status', 'completed')
            ->whereNotNull('ended_at')
            ->orderByDesc('ended_at')
            ->limit(100)
            ->get($sessionColumns);
        $sessions = $recentSessions
            ->concat($activeSessions)
            ->concat($recentCompletedSessions)
            ->unique('id')
            ->values();

        $sessionResults = Schema::hasTable('gaming_session_results')
            ? DB::table('gaming_session_results')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('session_id', $sessions->pluck('id'))
                ->get()
                ->keyBy('session_id')
            : collect();

        $sessionResultCorrections = Schema::hasTable('gaming_session_result_corrections')
            ? DB::table('gaming_session_result_corrections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('session_id', $sessions->pluck('id'))
                ->orderBy('revision')
                ->get()
                ->groupBy('session_id')
            : collect();

        $tariffs = DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when(! $canManage, fn ($query) => $query->where('is_active', true))
            ->where(function ($query) use ($branch): void {
                $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
            })
            ->orderBy('device_type')
            ->orderBy('name')
            ->get([
                'id', 'code', 'name', 'device_type',
                ...($canViewFinance ? ['rate_amount'] : []),
                'currency', 'billing_unit_minutes', 'minimum_units', 'branch_id', 'revision', 'is_active',
            ])
            ->map(fn (object $tariff): array => [
                'id' => (int) $tariff->id,
                'code' => $tariff->code,
                'name' => $tariff->name,
                'device_type' => $tariff->device_type,
                'rate_amount' => $canViewFinance && isset($tariff->rate_amount) ? (string) $tariff->rate_amount : null,
                'currency' => $tariff->currency,
                'billing_unit_minutes' => (int) $tariff->billing_unit_minutes,
                'minimum_units' => (int) $tariff->minimum_units,
                'branch_id' => $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                'revision' => (int) $tariff->revision,
                'is_active' => (bool) $tariff->is_active,
            ])
            ->values();

        $timePackages = DB::table('gaming_time_packages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('device_type')
            ->orderBy('included_minutes')
            ->orderBy('name')
            ->get([
                'id', 'tariff_id', 'code', 'name', 'device_type', 'included_minutes',
                ...($canViewFinance ? ['package_price'] : []),
                'currency', 'revision',
            ])
            ->map(fn (object $package): array => [
                'id' => (int) $package->id,
                'tariff_id' => (int) $package->tariff_id,
                'code' => $package->code,
                'name' => $package->name,
                'device_type' => $package->device_type,
                'included_minutes' => (int) $package->included_minutes,
                'package_price' => $canViewFinance && isset($package->package_price) ? (string) $package->package_price : null,
                'currency' => $package->currency,
            ])
            ->values();

        $catalogServices = DB::table('gaming_catalog_services')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get([
                'id', 'code', 'name', 'category', 'unit_name',
                ...($canViewFinance ? ['unit_price'] : []),
                'currency',
            ])
            ->map(fn (object $service): array => [
                'id' => (int) $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'category' => $service->category,
                'unit_name' => $service->unit_name,
                'unit_price' => $canViewFinance && isset($service->unit_price) ? (string) $service->unit_price : null,
                'currency' => $service->currency,
            ])
            ->values();

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canManageWorkspaceTariffs = $canManageConfiguration;
        $managedTariffs = $canManageConfiguration
            ? DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->orderBy('device_type')
                ->orderBy('name')
                ->get([
                    'id', 'code', 'name', 'device_type',
                    ...($canViewFinance ? ['rate_amount'] : []),
                    'currency', 'billing_unit_minutes', 'minimum_units', 'branch_id', 'revision', 'is_active',
                ])
                ->map(fn (object $tariff): array => [
                    'id' => (int) $tariff->id,
                    'code' => $tariff->code,
                    'name' => $tariff->name,
                    'device_type' => $tariff->device_type,
                    'rate_amount' => $canViewFinance && isset($tariff->rate_amount)
                        ? (string) $tariff->rate_amount
                        : null,
                    'currency' => $tariff->currency,
                    'billing_unit_minutes' => (int) $tariff->billing_unit_minutes,
                    'minimum_units' => (int) $tariff->minimum_units,
                    'branch_id' => $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                    'revision' => (int) $tariff->revision,
                    'is_active' => (bool) $tariff->is_active,
                    'canEdit' => $tariff->branch_id !== null || $canManageWorkspaceTariffs,
                ])
                ->values()
            : collect();

        $sessionPayments = $canViewFinance
            ? DB::table('gaming_session_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('session_id', $sessions->pluck('id'))
                ->orderBy('id')
                ->get()
                ->groupBy('session_id')
            : collect();
        $paymentAccountIds = $sessionPayments
            ->flatten(1)
            ->pluck('financial_account_id')
            ->filter()
            ->unique()
            ->values();
        $paymentAccounts = $canViewFinance && $paymentAccountIds->isNotEmpty()
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $paymentAccountIds)
                ->get(['id', 'name', 'type'])
                ->keyBy('id')
            : collect();

        $sessionBills = $canReadSessionInvoices
            ? DB::table('gaming_session_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('session_id', $sessions->pluck('id'))
                ->get()
                ->keyBy('session_id')
            : collect();

        $billItems = $canViewFinance && $sessionBills->isNotEmpty()
            ? DB::table('gaming_session_bill_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('bill_id', $sessionBills->pluck('id'))
                ->orderBy('id')
                ->get()
                ->groupBy('bill_id')
            : collect();

        $accounts = $canViewFinance
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('currency', $currency)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'currency', 'branch_id', 'shared_account_id'])
                ->values()
            : collect();

        $personalAccounts = collect();
        if ($canManageFinance) {
            $personalWorkspace = $tenant->personalWorkspace()->first();
            if ($personalWorkspace) {
                $personalRole = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $personalWorkspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->value('role');

                if ($personalRole !== null
                    && $this->permissions->allows((string) $personalRole, 'finance.manage', (int) $personalWorkspace->getKey())) {
                    $personalAccounts = DB::table('financial_accounts')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $personalWorkspace->getKey())
                        ->where('is_active', true)
                        ->where('currency', $currency)
                        ->orderBy('name')
                        ->get(['id', 'name', 'type', 'currency'])
                        ->map(static fn (object $account): object => (object) [
                            'id' => (int) $account->id,
                            'name' => $account->name,
                            'type' => $account->type,
                            'currency' => $account->currency,
                            'branch_id' => null,
                            'shared_account_id' => (int) $account->id,
                            'account_scope' => 'personal',
                        ]);
                }
            }
        }

        $personalAccountIds = $personalAccounts->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $accounts = $accounts
            ->reject(static fn (object $account): bool => $account->shared_account_id !== null
                && in_array((int) $account->shared_account_id, $personalAccountIds, true))
            ->merge($personalAccounts)
            ->values();
        $now = now()->getTimestamp();
        $activeByStation = $sessions
            ->where('status', 'active')
            ->keyBy('station_id');

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'currency' => $currency],
            'canManage' => $canManage,
            'matchResultsEnabled' => Schema::hasTable('gaming_session_results'),
            'canCorrectMatchResults' => $canManage
                && Schema::hasTable('gaming_session_result_corrections'),
            'tariffs' => $tariffs->values(),
            'managedTariffs' => $managedTariffs,
            'timePackages' => $timePackages,
            'catalogServices' => $catalogServices,
            'canViewFinance' => $canViewFinance,
            'canManageFinance' => $canManageFinance,
            'canReceivePayments' => $canReceivePayments,
            'canManageConfiguration' => $canManageConfiguration,
            'canViewReports' => $canViewReports,
            'canSettle' => $canSettle,
            'billingPrecision' => $billingCurrencySettings['precision'] ?? null,
            'billingRoundingMode' => $billingCurrencySettings['rounding_mode'] ?? null,
            'financialAccounts' => $accounts,
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'branches' => $availableBranches,
            'stations' => $stations->map(fn (object $station): array => [
                'id' => (int) $station->id,
                'code' => $station->code,
                'name' => $station->name,
                'deviceType' => $station->device_type,
                'capacity' => (int) $station->capacity,
                'status' => $station->status,
                'revision' => (int) $station->revision,
                'activeSession' => isset($activeByStation[$station->id])
                    ? $this->sessionPayload($activeByStation[$station->id], $now, $canViewFinance)
                    : null,
            ])->values(),
            'sessions' => $sessions->map(function (object $session) use ($now, $sessionPayments, $paymentAccounts, $sessionBills, $billItems, $sessionResults, $sessionResultCorrections, $canViewFinance, $canReadSessionInvoices): array {
                $payload = $this->sessionPayload($session, $now, $canViewFinance);

                if ($canViewFinance) {
                    $payments = $sessionPayments->get($session->id, collect())->map(function (object $payment) use ($paymentAccounts): array {
                        $paymentAccount = $paymentAccounts->get($payment->financial_account_id);

                        return [
                            'id' => (int) $payment->id,
                            'amount' => (string) $payment->amount,
                            'currency' => $payment->currency,
                            'paidAt' => $payment->paid_at,
                            'ledgerEntryId' => (int) $payment->ledger_entry_id,
                            'financialAccountName' => $paymentAccount?->name,
                            'paymentMethod' => $paymentAccount?->type,
                        ];
                    })->values();
                    $payload['payments'] = $payments;
                    $payload['payment'] = $payments->first();
                } else {
                    $payload['payments'] = collect();
                    $payload['payment'] = null;
                }

                if ($canReadSessionInvoices) {
                    $bill = $sessionBills->get($session->id);
                    $payload['bill'] = $bill ? [
                        'id' => (int) $bill->id,
                        'totalAmount' => (string) $bill->total_amount,
                        'paidAmount' => (string) $bill->paid_amount,
                        'remainingAmount' => Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount),
                        'currency' => $bill->currency,
                        'status' => $bill->status,
                        ...($canViewFinance ? [
                            'items' => $billItems->get($bill->id, collect())->map(fn (object $item): array => [
                                'id' => (int) $item->id,
                                'type' => $item->line_type,
                                'description' => $item->description,
                                'quantity' => (string) $item->quantity,
                                'unitPrice' => (string) $item->unit_price,
                                'totalAmount' => (string) $item->total_amount,
                            ])->values(),
                        ] : []),
                    ] : null;
                } else {
                    $payload['bill'] = null;
                }

                $result = $sessionResults->get($session->id);
                $corrections = $sessionResultCorrections->get($session->id, collect());
                if ($result) {
                    $history = collect([[
                        'revision' => 1,
                        'winnerName' => $result->winner_name,
                        'loserName' => $result->loser_name,
                        'recordedAt' => $result->recorded_at,
                        'actorUserId' => (int) $result->recorded_by,
                        'reason' => null,
                    ]])->concat($corrections->map(fn (object $correction): array => [
                        'revision' => (int) $correction->revision,
                        'winnerName' => $correction->winner_name,
                        'loserName' => $correction->loser_name,
                        'recordedAt' => $correction->occurred_at,
                        'actorUserId' => (int) $correction->actor_user_id,
                        'reason' => $correction->reason,
                        'previousWinnerName' => $correction->previous_winner_name,
                        'previousLoserName' => $correction->previous_loser_name,
                    ]))->values();

                    $effectiveResult = $history->last();
                    $payload['result'] = [
                        ...$effectiveResult,
                        'history' => $history,
                    ];
                } else {
                    $payload['result'] = null;
                }

                return $payload;
            })->values(),
        ];
    }

    public function correctSessionResult(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        int $expectedRevision,
        string $winnerName,
        string $loserName,
        string $reason,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $expectedRevision,
            $winnerName,
            $loserName,
            $reason,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);

            $winnerName = trim($winnerName);
            $loserName = trim($loserName);
            $reason = trim($reason);

            if ($winnerName === '' || $loserName === '' || mb_strtolower($winnerName, 'UTF-8') === mb_strtolower($loserName, 'UTF-8')) {
                throw ValidationException::withMessages([
                    'loser_name' => 'نام برنده و بازنده باید غیرخالی و متفاوت باشد.',
                ]);
            }

            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'دلیل اصلاح نتیجه الزامی است.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => (int) $actor->getKey(),
                'session_id' => $sessionId,
                'expected_revision' => $expectedRevision,
                'winner_name' => $winnerName,
                'loser_name' => $loserName,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);

            if ($session->status !== 'completed') {
                throw ValidationException::withMessages([
                    'session' => 'فقط نتیجه نشست تکمیل‌شده قابل اصلاح است.',
                ]);
            }

            $existingCorrection = DB::table('gaming_session_result_corrections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingCorrection) {
                if (! hash_equals((string) $existingCorrection->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای اصلاح متفاوتی استفاده شده است.',
                    ]);
                }

                return;
            }

            $originalResult = DB::table('gaming_session_results')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($originalResult, 404);

            $latestCorrection = DB::table('gaming_session_result_corrections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $sessionId)
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first();

            $currentRevision = $latestCorrection ? (int) $latestCorrection->revision : 1;
            if ($currentRevision !== $expectedRevision) {
                abort(409, 'نتیجه مسابقه توسط کاربر دیگری اصلاح شده است؛ تاریخچه را تازه‌سازی کنید.');
            }

            $previousWinner = $latestCorrection?->winner_name ?? $originalResult->winner_name;
            $previousLoser = $latestCorrection?->loser_name ?? $originalResult->loser_name;
            if (mb_strtolower($previousWinner, 'UTF-8') === mb_strtolower($winnerName, 'UTF-8')
                && mb_strtolower($previousLoser, 'UTF-8') === mb_strtolower($loserName, 'UTF-8')) {
                throw ValidationException::withMessages([
                    'winner_name' => 'نتیجه جدید با آخرین نتیجه ثبت‌شده تفاوتی ندارد.',
                ]);
            }

            $occurredAt = now();
            $correctionId = (int) DB::table('gaming_session_result_corrections')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $sessionId,
                'revision' => $currentRevision + 1,
                'previous_winner_name' => $previousWinner,
                'previous_loser_name' => $previousLoser,
                'winner_name' => $winnerName,
                'loser_name' => $loserName,
                'reason' => $reason,
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => $occurredAt,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.session.result_corrected',
                $correctionId,
                [
                    'branch_id' => (int) $branch->id,
                    'session_id' => (int) $sessionId,
                    'revision' => $currentRevision + 1,
                ],
            );
        });
    }

    public function reportData(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);

        abort_unless($organization, 404);

        $timezone = is_string($organization->timezone) && $organization->timezone !== ''
            ? $organization->timezone
            : config('app.timezone');

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        if (! $this->permissions->allows($workspaceRole, 'reports.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('برای مشاهده گزارش‌های مدیریتی گیم‌نت، مجوز گزارش لازم است.');
        }

        $fromAt = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $toAt = CarbonImmutable::parse($to, $timezone)->endOfDay()->utc();

        $summary = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('status', 'completed')
            ->whereNotNull('ended_at')
            ->whereBetween('ended_at', [$fromAt, $toAt])
            ->selectRaw('COUNT(*) as completed_sessions')
            ->selectRaw('COALESCE(SUM(duration_seconds), 0) as duration_seconds')
            ->selectRaw('COALESCE(AVG(duration_seconds), 0) as average_duration_seconds')
            ->first();

        $matchResults = DB::table('gaming_session_results as results')
            ->join('gaming_sessions as sessions', function ($join): void {
                $join->on('sessions.id', '=', 'results.session_id')
                    ->on('sessions.tenant_id', '=', 'results.tenant_id')
                    ->on('sessions.workspace_id', '=', 'results.workspace_id')
                    ->on('sessions.branch_id', '=', 'results.branch_id');
            })
            ->where('results.tenant_id', $tenant->getKey())
            ->where('results.workspace_id', $workspace->getKey())
            ->where('results.branch_id', $branch->id)
            ->where('sessions.status', 'completed')
            ->whereBetween('sessions.ended_at', [$fromAt, $toAt])
            ->count();

        $canViewFinance = $this->permissions->allows((string) $workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $this->permissions->allows((string) $workspaceRole, 'finance.manage', (int) $workspace->getKey());

        $financial = null;
        if ($canViewFinance) {
            $bills = DB::table('gaming_session_bills as bills')
                ->join('gaming_sessions as sessions', function ($join): void {
                    $join->on('sessions.id', '=', 'bills.session_id')
                        ->on('sessions.tenant_id', '=', 'bills.tenant_id')
                        ->on('sessions.workspace_id', '=', 'bills.workspace_id')
                        ->on('sessions.branch_id', '=', 'bills.branch_id');
                })
                ->where('bills.tenant_id', $tenant->getKey())
                ->where('bills.workspace_id', $workspace->getKey())
                ->where('bills.branch_id', $branch->id)
                ->where('sessions.status', 'completed')
                ->whereBetween('sessions.ended_at', [$fromAt, $toAt])
                ->selectRaw('COALESCE(SUM(bills.total_amount), 0) as billed_amount')
                ->selectRaw('COALESCE(SUM(bills.paid_amount), 0) as paid_amount')
                ->first();

            $billedAmount = (string) ($bills->billed_amount ?? '0');
            $paidAmount = (string) ($bills->paid_amount ?? '0');

            $financial = [
                'currency' => strtoupper((string) $organization->currency),
                'billedAmount' => $billedAmount,
                'paidAmount' => $paidAmount,
                'outstandingAmount' => Decimal::subtract($billedAmount, $paidAmount),
            ];
        }

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
            ],
            'branch' => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
            ],
            'filters' => [
                'from' => $from,
                'to' => $to,
                'timezone' => $timezone,
            ],
            'canViewFinance' => $canViewFinance,
            'summary' => [
                'completedSessions' => (int) ($summary->completed_sessions ?? 0),
                'durationSeconds' => (int) ($summary->duration_seconds ?? 0),
                'averageDurationSeconds' => (int) round((float) ($summary->average_duration_seconds ?? 0)),
                'matchResults' => (int) $matchResults,
            ],
            'financial' => $financial,
            'generatedAt' => now()->utc()->toIso8601String(),
        ];
    }

    private function recordConfigurationEvent(
        int $tenantId,
        int $workspaceId,
        ?int $branchId,
        string $subjectType,
        int $subjectId,
        string $eventKey,
        ?int $fromRevision,
        int $toRevision,
        string $idempotencyKey,
        string $payloadHash,
        User $actor,
        array $metadata = [],
    ): void {
        DB::table('gaming_configuration_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'event_key' => $eventKey,
            'from_revision' => $fromRevision,
            'to_revision' => $toRevision,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'actor_user_id' => $actor->getKey(),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertConfigurationIdempotency(
        int $tenantId,
        int $workspaceId,
        string $idempotencyKey,
        string $payloadHash,
    ): bool {
        $event = DB::table('gaming_configuration_events')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if (! $event) {
            return false;
        }

        if (! hash_equals((string) $event->payload_hash, $payloadHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'این کلید برای تغییر دیگری در پیکربندی گیم‌نت استفاده شده است.',
            ]);
        }

        return true;
    }

    public function updateStation(
        int $workspaceId,
        int $branchId,
        int $stationId,
        User $actor,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $stationId, $actor, $expectedRevision, $data): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $capacity = (int) $data['capacity'];

            if ($name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || $capacity < 1
                || $capacity > 50) {
                throw ValidationException::withMessages([
                    'station' => 'مشخصات ایستگاه معتبر نیست.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'station_id' => $stationId,
                'expected_revision' => $expectedRevision,
                'name' => $name,
                'device_type' => $deviceType,
                'capacity' => $capacity,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($this->assertConfigurationIdempotency(
                $tenant->getKey(),
                $workspace->getKey(),
                $idempotencyKey,
                $payloadHash,
            )) {

                return;
            }

            if ((int) $station->revision !== $expectedRevision) {
                abort(409, 'مشخصات ایستگاه توسط کاربر دیگری تغییر کرده است.');
            }

            $code = (string) $station->code;

            if (! in_array($station->status, ['available', 'needs_review', 'out_of_service'], true)) {
                throw ValidationException::withMessages([
                    'station' => 'فقط ایستگاه بدون نشست فعال قابل ویرایش است.',
                ]);
            }

            $duplicateCode = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->where('id', '!=', $stationId)
                ->exists();

            if ($duplicateCode) {
                throw ValidationException::withMessages([
                    'code' => 'این کد ایستگاه در همین شعبه قبلاً ثبت شده است.',
                ]);
            }

            $hasActiveSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $stationId)
                ->where('status', 'active')
                ->exists();

            $hasActiveReservation = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where(function ($query) use ($stationId): void {
                    $query->where('station_id', $stationId)
                        ->orWhere('preferred_station_id', $stationId);
                })
                ->whereIn('status', ['pending', 'confirmed', 'arrived', 'in_session'])
                ->exists();

            $hasAssignedWaitlist = DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $stationId)
                ->where('status', 'assigned')
                ->exists();

            if ($hasActiveSession || $hasActiveReservation || $hasAssignedWaitlist) {
                throw ValidationException::withMessages([
                    'station' => 'ایستگاه دارای نشست، رزرو یا نوبت تخصیص‌یافته است و مشخصات اصلی آن قابل تغییر نیست.',
                ]);
            }

            $nextRevision = $expectedRevision + 1;
            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->update([
                    'code' => $code,
                    'name' => $name,
                    'device_type' => $deviceType,
                    'capacity' => $capacity,
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                'station',
                $stationId,
                'updated',
                $expectedRevision,
                $nextRevision,
                $idempotencyKey,
                $payloadHash,
                $actor,
                [
                    'code' => $code,
                    'device_type' => $deviceType,
                    'capacity' => $capacity,
                ],
            );

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.station.updated', $stationId, [
                'branch_id' => (int) $branch->id,
                'revision' => $nextRevision,
                'device_type' => $deviceType,
                'capacity' => $capacity,
            ]);
        });
    }

    public function updateTariff(
        int $workspaceId,
        int $branchId,
        int $tariffId,
        User $actor,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $tariffId, $actor, $expectedRevision, $data): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);

            $tariff = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->lockForUpdate()
                ->first();

            abort_unless($tariff, 404);

            if ($tariff->branch_id === null) {
                $workspaceRole = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->value('role');

                if (! $this->permissions->allows((string) $workspaceRole, 'gaming.manage', (int) $workspace->getKey())) {
                    throw new AuthorizationException('فقط مدیر دارای مجوز سطح Workspace می‌تواند تعرفه سراسری را تغییر دهد.');
                }
            }

            $code = (string) $tariff->code;
            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $rateAmount = trim((string) $data['rate_amount']);
            $unitMinutes = (int) $data['billing_unit_minutes'];
            $minimumUnits = (int) $data['minimum_units'];
            $currency = strtoupper(trim((string) $data['currency']));
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));

            if ($name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $rateAmount)
                || ! preg_match('/[1-9]/', $rateAmount)
                || $unitMinutes < 1 || $unitMinutes > 1440
                || $minimumUnits < 1 || $minimumUnits > 1000
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || $currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff' => 'مشخصات تعرفه یا واحد پول با تنظیمات سازمان معتبر نیست.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'tariff_id' => $tariffId,
                'expected_revision' => $expectedRevision,
                'code' => $code,
                'name' => $name,
                'device_type' => $deviceType,
                'rate_amount' => $rateAmount,
                'currency' => $currency,
                'billing_unit_minutes' => $unitMinutes,
                'minimum_units' => $minimumUnits,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($this->assertConfigurationIdempotency(
                $tenant->getKey(),
                $workspace->getKey(),
                $idempotencyKey,
                $payloadHash,
            )) {

                return;
            }

            if ((int) $tariff->revision !== $expectedRevision) {
                abort(409, 'تعرفه توسط کاربر دیگری تغییر کرده است.');
            }

            $duplicateCode = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $tariff->branch_id)
                ->where('code', $code)
                ->where('id', '!=', $tariffId)
                ->exists();

            if ($duplicateCode) {
                throw ValidationException::withMessages([
                    'code' => 'کد تعرفه در همین محدوده تکراری است.',
                ]);
            }

            $nextRevision = $expectedRevision + 1;
            DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->update([
                    'code' => $code,
                    'name' => $name,
                    'device_type' => $deviceType,
                    'rate_amount' => $rateAmount,
                    'currency' => $currency,
                    'billing_unit_minutes' => $unitMinutes,
                    'minimum_units' => $minimumUnits,
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                'tariff',
                $tariffId,
                'updated',
                $expectedRevision,
                $nextRevision,
                $idempotencyKey,
                $payloadHash,
                $actor,
                [
                    'device_type' => $deviceType,
                    'currency' => $currency,
                    'billing_unit_minutes' => $unitMinutes,
                    'minimum_units' => $minimumUnits,
                ],
            );

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.tariff.updated', $tariffId, [
                'branch_id' => $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                'revision' => $nextRevision,
                'device_type' => $deviceType,
                'currency' => $currency,
            ]);
        });
    }

    public function setTariffStatus(
        int $workspaceId,
        int $branchId,
        int $tariffId,
        User $actor,
        int $expectedRevision,
        bool $isActive,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $tariffId, $actor, $expectedRevision, $isActive, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);
            $this->assertIdempotencyKey($idempotencyKey);

            $tariff = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->lockForUpdate()
                ->first();

            abort_unless($tariff, 404);

            if ($tariff->branch_id === null) {
                $workspaceRole = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->value('role');

                if (! $this->permissions->allows((string) $workspaceRole, 'gaming.manage', (int) $workspace->getKey())) {
                    throw new AuthorizationException('فقط مدیر دارای مجوز سطح Workspace می‌تواند تعرفه سراسری را تغییر دهد.');
                }
            }
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'tariff_id' => $tariffId,
                'expected_revision' => $expectedRevision,
                'is_active' => $isActive,
            ], JSON_THROW_ON_ERROR));

            if ($this->assertConfigurationIdempotency(
                $tenant->getKey(),
                $workspace->getKey(),
                $idempotencyKey,
                $payloadHash,
            )) {

                return;
            }

            if ((int) $tariff->revision !== $expectedRevision) {
                abort(409, 'تعرفه توسط کاربر دیگری تغییر کرده است.');
            }

            if ((bool) $tariff->is_active === $isActive) {

                return;
            }

            $nextRevision = $expectedRevision + 1;
            DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->update([
                    'is_active' => $isActive,
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                'tariff',
                $tariffId,
                'status_changed',
                $expectedRevision,
                $nextRevision,
                $idempotencyKey,
                $payloadHash,
                $actor,
                ['is_active' => $isActive],
            );

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.tariff.status_changed', $tariffId, [
                'branch_id' => $tariff->branch_id === null ? null : (int) $tariff->branch_id,
                'is_active' => $isActive,
                'revision' => $nextRevision,
            ]);
        });
    }

    public function createStation(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);

            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $capacity = (int) $data['capacity'];

            if ($name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || $capacity < 1
                || $capacity > 50) {
                throw ValidationException::withMessages([
                    'station' => 'اطلاعات ایستگاه معتبر نیست.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'branch_id' => (int) $branch->id,
                'name' => $name,
                'device_type' => $deviceType,
                'capacity' => $capacity,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('gaming_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای ایستگاه دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingEvent->subject_id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'branch:'.$branch->id,
                'gaming.station.'.$deviceType,
                $this->deviceTypeCodePrefix($deviceType),
                'gaming_stations',
                'code',
                ['branch_id' => (int) $branch->id],
            );

            if (DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'این کد ایستگاه در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('gaming_stations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'code' => $code,
                'name' => $name,
                'device_type' => $deviceType,
                'capacity' => $capacity,
                'status' => 'available',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                'station',
                $id,
                'created',
                null,
                1,
                $idempotencyKey,
                $payloadHash,
                $actor,
                [
                    'code' => $code,
                    'device_type' => $deviceType,
                    'capacity' => $capacity,
                ],
            );

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.station.created',
                $id,
                ['branch_id' => (int) $branch->id, 'device_type' => $deviceType, 'capacity' => $capacity],
            );

            return $id;
        });
    }

    public function transitionStationStatus(
        int $workspaceId,
        int $branchId,
        int $stationId,
        User $actor,
        int $expectedRevision,
        string $nextStatus,
        string $reason,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $stationId,
            $actor,
            $expectedRevision,
            $nextStatus,
            $reason,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $reason = trim($reason);

            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages([
                    'reason' => 'برای تغییر وضعیت ایستگاه، دلیل معتبر الزامی است.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'station_id' => $stationId,
                'expected_revision' => $expectedRevision,
                'next_status' => $nextStatus,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('gaming_station_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->station_id !== $stationId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای تغییر وضعیت دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            if ((int) $station->revision !== $expectedRevision) {
                abort(409, 'وضعیت ایستگاه توسط کاربر دیگری تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.');
            }

            $hasActiveSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'active')
                ->exists();
            $hasActiveReservation = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                ->where('ends_at', '>', now()->utc())
                ->exists();
            $hasAssignedWaitlist = DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'assigned')
                ->exists();

            if ($hasActiveSession || $hasActiveReservation || $hasAssignedWaitlist) {
                throw ValidationException::withMessages([
                    'station_id' => 'تا پایان نشست فعال، تغییر وضعیت عملیاتی ایستگاه مجاز نیست.',
                ]);
            }

            $allowedTransitions = match ($station->status) {
                'available' => ['needs_review'],
                'needs_review' => ['available', 'out_of_service'],
                'out_of_service' => ['available'],
                default => [],
            };

            if (! in_array($nextStatus, $allowedTransitions, true)) {
                throw ValidationException::withMessages([
                    'status' => 'انتقال وضعیت انتخاب‌شده برای این ایستگاه مجاز نیست.',
                ]);
            }

            $occurredAt = now();

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => $nextStatus,
                    'revision' => (int) $station->revision + 1,
                    'updated_at' => $occurredAt,
                ]);

            DB::table('gaming_station_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'station_id' => $station->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => $station->status,
                'to_status' => $nextStatus,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.station.status_changed',
                (int) $station->id,
                [
                    'branch_id' => (int) $branch->id,
                    'before' => $station->status,
                    'after' => $nextStatus,
                    'has_reason' => true,
                ],
            );
        });
    }

    public function createCatalogService(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            $this->assertIdempotencyKey($idempotencyKey);

            $name = trim((string) ($data['name'] ?? ''));
            $category = strtolower(trim((string) ($data['category'] ?? 'other')));
            $unitName = trim((string) ($data['unit_name'] ?? 'عدد'));
            $unitPrice = trim((string) ($data['unit_price'] ?? ''));
            $currency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));

            if ($name === '' || mb_strlen($name) > 120
                || ! in_array($category, ['food', 'drink', 'accessory', 'rental', 'other'], true)
                || $unitName === '' || mb_strlen($unitName) > 24
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $unitPrice)
                || Decimal::compare($unitPrice, '0') <= 0) {
                throw ValidationException::withMessages([
                    'service' => 'مشخصات خدمت جانبی و قیمت واحد معتبر نیست.',
                ]);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace, $currency);
            $unitPrice = $this->normalizeCurrencyAmount($unitPrice, $currencySettings);
            if (Decimal::compare($unitPrice, '0') <= 0) {
                throw ValidationException::withMessages([
                    'unit_price' => 'قیمت خدمت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'branch_id' => (int) $branch->id,
                'name' => $name,
                'category' => $category,
                'unit_name' => $unitName,
                'unit_price' => $unitPrice,
                'currency' => $currency,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($this->assertConfigurationIdempotency(
                $tenant->getKey(),
                $workspace->getKey(),
                $idempotencyKey,
                $payloadHash,
            )) {
                $existing = DB::table('gaming_configuration_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                return (int) $existing->subject_id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'branch:'.$branch->id,
                'gaming.service',
                'SVC',
                'gaming_catalog_services',
                'code',
                ['branch_id' => (int) $branch->id],
            );

            $duplicate = DB::table('gaming_catalog_services')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'کد خدمت در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $serviceId = (int) DB::table('gaming_catalog_services')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'unit_name' => $unitName,
                'unit_price' => $unitPrice,
                'currency' => $currency,
                'is_active' => true,
                'revision' => 1,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordConfigurationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                'service',
                $serviceId,
                'created',
                null,
                1,
                $idempotencyKey,
                $payloadHash,
                $actor,
                ['category' => $category, 'currency' => $currency],
            );
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.service.created', $serviceId, [
                'branch_id' => $branch->id,
                'category' => $category,
                'currency' => $currency,
            ]);

            return $serviceId;
        });
    }

    public function createTimePackage(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertGamingConfigurationPermission($workspace->getKey(), $tenant->getKey(), $branch->id, $actor);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            $this->assertIdempotencyKey($idempotencyKey);
            $tariffId = (int) ($data['tariff_id'] ?? 0);
            $name = trim((string) ($data['name'] ?? ''));
            $includedMinutes = (int) ($data['included_minutes'] ?? 0);
            $packagePrice = trim((string) ($data['package_price'] ?? ''));

            if ($name === '' || mb_strlen($name) > 120
                || $includedMinutes < 1 || $includedMinutes > 1440
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $packagePrice)
                || Decimal::compare($packagePrice, '0') <= 0) {
                throw ValidationException::withMessages([
                    'time_package' => 'مشخصات بسته زمانی و مبلغ آن معتبر نیست.',
                ]);
            }

            $tariff = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->where('is_active', true)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->lockForUpdate()
                ->first();

            abort_unless($tariff, 404);
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));
            if ($tariff->currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff_id' => 'واحد پول تعرفه با واحد پول سازمان یکسان نیست.',
                ]);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace, $organizationCurrency);
            $packagePrice = $this->normalizeCurrencyAmount($packagePrice, $currencySettings);
            if (Decimal::compare($packagePrice, '0') <= 0) {
                throw ValidationException::withMessages([
                    'package_price' => 'قیمت بسته پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'branch_id' => (int) $branch->id,
                'tariff_id' => $tariffId,
                'name' => $name,
                'included_minutes' => $includedMinutes,
                'package_price' => $packagePrice,
                'currency' => $organizationCurrency,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('gaming_time_packages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای بسته زمانی دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $packageDeviceType = strtolower((string) $tariff->device_type);
            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'branch:'.$branch->id,
                'gaming.package.'.$packageDeviceType,
                'PKG-'.$this->deviceTypeCodePrefix($packageDeviceType),
                'gaming_time_packages',
                'code',
                ['branch_id' => (int) $branch->id],
            );

            $duplicate = DB::table('gaming_time_packages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'کد بسته زمانی در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('gaming_time_packages')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'tariff_id' => $tariffId,
                'code' => $code,
                'name' => $name,
                'device_type' => $tariff->device_type,
                'included_minutes' => $includedMinutes,
                'package_price' => $packagePrice,
                'currency' => $organizationCurrency,
                'is_active' => true,
                'revision' => 1,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.time_package.created', $id, [
                'branch_id' => (int) $branch->id,
                'tariff_id' => $tariffId,
                'included_minutes' => $includedMinutes,
                'currency' => $organizationCurrency,
            ]);

            return $id;
        });
    }

    public function addSessionService(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        int $serviceId,
        string $quantity,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $serviceId,
            $quantity,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);

            if (! preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,4})?$/', $quantity)
                || Decimal::compare($quantity, '0') <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'تعداد خدمت باید مثبت و حداکثر چهار رقم اعشار داشته باشد.',
                ]);
            }

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();
            abort_unless($session, 404);

            if ($session->status !== 'active') {
                throw ValidationException::withMessages([
                    'session' => 'خدمت جانبی فقط در زمان فعال بودن نشست قابل افزودن است.',
                ]);
            }

            $service = DB::table('gaming_catalog_services')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $serviceId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            abort_unless($service, 404);

            if ($service->currency !== $session->currency_snapshot) {
                throw ValidationException::withMessages([
                    'service_id' => 'واحد پول خدمت با تعرفه نشست یکسان نیست.',
                ]);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace, (string) $session->currency_snapshot);
            $lineTotal = $this->multiplyCurrencyAmounts((string) $service->unit_price, $quantity, $currencySettings);
            if (Decimal::compare($lineTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'مبلغ خدمت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'session_id' => $sessionId,
                'service_id' => $serviceId,
                'quantity' => $quantity,
                'unit_price' => (string) $service->unit_price,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('gaming_session_services')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای خدمت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $serviceLineId = (int) DB::table('gaming_session_services')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $sessionId,
                'service_id' => $serviceId,
                'service_name_snapshot' => $service->name,
                'category_snapshot' => $service->category,
                'unit_name_snapshot' => $service->unit_name,
                'quantity' => $quantity,
                'unit_price' => $service->unit_price,
                'total_amount' => $lineTotal,
                'currency' => $service->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'added_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.session.service_added', $sessionId, [
                'branch_id' => $branch->id,
                'service_line_id' => $serviceLineId,
                'service_id' => $serviceId,
                'quantity' => $quantity,
                'total_amount' => $lineTotal,
                'currency' => $service->currency,
            ]);

            return $serviceLineId;
        });
    }

    public function startSession(
        int $workspaceId,
        int $branchId,
        int $stationId,
        ?int $tariffId,
        User $actor,
        string $idempotencyKey,
        ?int $reservationId = null,
        ?int $waitlistEntryId = null,
        ?int $timePackageId = null,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $stationId,
            $tariffId,
            $actor,
            $idempotencyKey,
            $reservationId,
            $waitlistEntryId,
            $timePackageId,
        ): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $startPayload = [
                'actor_id' => $actor->getKey(),
                'station_id' => $stationId,
                'tariff_id' => $tariffId,
                'reservation_id' => $reservationId,
                'waitlist_entry_id' => $waitlistEntryId,
            ];
            if ($timePackageId !== null) {
                $startPayload['time_package_id'] = $timePackageId;
            }
            $payloadHash = hash('sha256', json_encode($startPayload, JSON_THROW_ON_ERROR));

            $existing = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('start_idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->start_payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای شروع نشست دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            if (DB::table('gaming_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->exists()) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای رویداد دیگری استفاده شده است.',
                ]);
            }

            if ($reservationId !== null && $waitlistEntryId !== null) {
                throw ValidationException::withMessages([
                    'reservation_id' => 'یک نشست نمی‌تواند هم‌زمان از رزرو و صف انتظار استفاده کند.',
                ]);
            }

            $nowUtc = now()->utc();
            $reservation = null;
            if ($reservationId !== null) {
                $reservation = DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservationId)
                    ->where('station_id', $stationId)
                    ->lockForUpdate()
                    ->first();

                if (! $reservation) {
                    throw ValidationException::withMessages([
                        'reservation_id' => 'رزرو برای ایستگاه و شعبه انتخاب‌شده پیدا نشد.',
                    ]);
                }
            }

            $waitlistEntry = null;
            if ($waitlistEntryId !== null) {
                $waitlistEntry = DB::table('gaming_waitlist_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $waitlistEntryId)
                    ->where('station_id', $stationId)
                    ->lockForUpdate()
                    ->first();

                if (! $waitlistEntry) {
                    throw ValidationException::withMessages([
                        'waitlist_entry_id' => 'نوبت برای ایستگاه و شعبه انتخاب‌شده پیدا نشد.',
                    ]);
                }
            }

            // Reservation confirmation uses reservation -> station; waitlist
            // assignment uses entry -> station. Lock the selected source record
            // first so session start follows the same order and avoids deadlocks.
            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            $tariffQuery = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('device_type', $station->device_type)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                });

            if ($tariffId === null) {
                $matchingTariffs = (clone $tariffQuery)
                    ->orderBy('id')
                    ->limit(2)
                    ->lockForUpdate()
                    ->get();

                if ($matchingTariffs->count() !== 1) {
                    throw ValidationException::withMessages([
                        'tariff_id' => $matchingTariffs->isEmpty()
                            ? 'برای نوع این ایستگاه تعرفه فعال تعریف نشده است.'
                            : 'برای این ایستگاه چند تعرفه فعال وجود دارد؛ یکی را انتخاب کنید.',
                    ]);
                }

                $tariff = $matchingTariffs->first();
                $tariffId = (int) $tariff->id;
            } else {
                $tariff = $tariffQuery
                    ->where('id', $tariffId)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $tariff) {
                throw ValidationException::withMessages([
                    'tariff_id' => 'تعرفه فعال و سازگار با نوع ایستگاه انتخاب کنید.',
                ]);
            }

            $timePackage = null;
            if ($timePackageId !== null) {
                $timePackage = DB::table('gaming_time_packages')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $timePackageId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $timePackage
                    || (int) $timePackage->tariff_id !== (int) $tariff->id
                    || $timePackage->device_type !== $station->device_type) {
                    throw ValidationException::withMessages([
                        'time_package_id' => 'بسته زمانی فعال و سازگار با تعرفه و ایستگاه انتخاب کنید.',
                    ]);
                }
            }

            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));
            if ($tariff->currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff_id' => 'واحد پول تعرفه با واحد پول سازمان یکسان نیست.',
                ]);
            }

            if ($station->status !== 'available') {
                throw ValidationException::withMessages([
                    'station_id' => 'این ایستگاه در حال حاضر آماده شروع نشست نیست.',
                ]);
            }

            if ($reservation !== null) {
                if ($reservation->status !== 'arrived'
                    || $reservation->device_type !== $station->device_type
                    || CarbonImmutable::parse((string) $reservation->starts_at, 'UTC')->greaterThan($nowUtc)
                    || CarbonImmutable::parse((string) $reservation->ends_at, 'UTC')->lessThanOrEqualTo($nowUtc)) {
                    throw ValidationException::withMessages([
                        'reservation_id' => 'رزرو حاضر و معتبر برای این ایستگاه و زمان پیدا نشد.',
                    ]);
                }
            } elseif ($waitlistEntryId === null) {
                $reservedStation = DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('station_id', $station->id)
                    ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                    ->where('ends_at', '>', $nowUtc)
                    ->exists();

                if ($reservedStation) {
                    throw ValidationException::withMessages([
                        'station_id' => 'این ایستگاه برای رزرو فعلی یا آینده نگه داشته شده است.',
                    ]);
                }
            }

            if ($waitlistEntry !== null) {
                if ($waitlistEntry->status !== 'assigned'
                    || (int) $waitlistEntry->station_id !== (int) $station->id
                    || $waitlistEntry->device_type !== $station->device_type
                    || (int) $waitlistEntry->party_size > (int) $station->capacity) {
                    throw ValidationException::withMessages([
                        'waitlist_entry_id' => 'نوبت تخصیص‌یافته با ایستگاه انتخاب‌شده سازگار نیست.',
                    ]);
                }

                $stationHasReservation = DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('station_id', $station->id)
                    ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                    ->where('ends_at', '>', $nowUtc)
                    ->exists();

                if ($stationHasReservation) {
                    throw ValidationException::withMessages([
                        'waitlist_entry_id' => 'این ایستگاه برای رزرو دیگری نگه داشته شده است و به صف انتظار تخصیص نمی‌یابد.',
                    ]);
                }
            }

            $activeSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($activeSession) {
                throw ValidationException::withMessages([
                    'station_id' => 'برای این ایستگاه نشست فعال وجود دارد.',
                ]);
            }

            $startedAt = now();
            $sessionId = (int) DB::table('gaming_sessions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'station_id' => $station->id,
                'reservation_id' => $reservation?->id,
                'waitlist_entry_id' => $waitlistEntry?->id,
                'tariff_id' => $tariff->id,
                'time_package_id' => $timePackage?->id,
                'time_package_name_snapshot' => $timePackage?->name,
                'time_package_minutes_snapshot' => $timePackage?->included_minutes,
                'time_package_price_snapshot' => $timePackage?->package_price,
                'rate_snapshot' => $tariff->rate_amount,
                'currency_snapshot' => $tariff->currency,
                'billing_unit_minutes_snapshot' => $tariff->billing_unit_minutes,
                'minimum_units_snapshot' => $tariff->minimum_units,
                'charge_amount' => null,
                'created_by' => $actor->getKey(),
                'status' => 'active',
                'revision' => 1,
                'active_station_key' => $station->id,
                'start_idempotency_key' => $idempotencyKey,
                'start_payload_hash' => $payloadHash,
                'started_at' => $startedAt,
                'ended_at' => null,
                'duration_seconds' => null,
                'end_idempotency_key' => null,
                'end_payload_hash' => null,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ]);

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => 'busy',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $startedAt,
                ]);

            if ($reservation !== null) {
                DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservation->id)
                    ->update(['status' => 'in_session', 'revision' => DB::raw('revision + 1'), 'updated_at' => $startedAt]);

                $reservationEventKey = hash('sha256', 'gaming.reservation.session-started:'.$sessionId);
                $reservationHash = hash('sha256', json_encode([
                    'session_id' => $sessionId,
                    'reservation_id' => (int) $reservation->id,
                    'station_id' => (int) $station->id,
                ], JSON_THROW_ON_ERROR));
                $this->recordReservationEvent(
                    $tenant->getKey(), $workspace->getKey(), $branch->id,
                    (int) $reservation->id, $actor, 'arrived', 'in_session',
                    (int) $station->id, null, $reservationEventKey, $reservationHash,
                );
            }

            if ($waitlistEntry !== null) {
                DB::table('gaming_waitlist_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $waitlistEntry->id)
                    ->update([
                        'status' => 'in_session',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => $startedAt,
                    ]);

                $waitlistEventKey = hash('sha256', 'gaming.waitlist.session-started:'.$sessionId);
                $waitlistHash = hash('sha256', json_encode([
                    'session_id' => $sessionId,
                    'entry_id' => (int) $waitlistEntry->id,
                    'station_id' => (int) $station->id,
                ], JSON_THROW_ON_ERROR));
                $this->recordWaitlistEvent(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $branch->id,
                    (int) $waitlistEntry->id,
                    $actor,
                    'assigned',
                    'in_session',
                    (int) $station->id,
                    null,
                    $waitlistEventKey,
                    $waitlistHash,
                );
            }

            DB::table('gaming_session_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $sessionId,
                'actor_user_id' => $actor->getKey(),
                'from_status' => null,
                'to_status' => 'active',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => null,
                'occurred_at' => $startedAt,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.session.started',
                $sessionId,
                [
                    'branch_id' => (int) $branch->id,
                    'station_id' => (int) $station->id,
                    'device_type' => $station->device_type,
                ],
            );

            return $sessionId;
        });
    }

    private function createSessionBill(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        object $session,
        ?string $timeAmount,
    ): int {
        $serviceLines = DB::table('gaming_session_services')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('session_id', $session->id)
            ->orderBy('id')
            ->get();

        $servicesAmount = '0.0000';
        foreach ($serviceLines as $serviceLine) {
            $servicesAmount = Decimal::add($servicesAmount, (string) $serviceLine->total_amount);
        }

        $timeAmount = $timeAmount ?? '0.0000';
        $totalAmount = Decimal::add($timeAmount, $servicesAmount);
        $currency = (string) ($session->currency_snapshot ?? $serviceLines->first()?->currency ?? 'XXX');

        $billId = (int) DB::table('gaming_session_bills')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'session_id' => $session->id,
            'bill_number' => 'GS-'.$session->id,
            'currency' => $currency,
            'time_amount' => $timeAmount,
            'services_amount' => $servicesAmount,
            'total_amount' => $totalAmount,
            'paid_amount' => '0.0000',
            'status' => Decimal::compare($totalAmount, '0') > 0 ? 'open' : 'settled',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (Decimal::compare($timeAmount, '0') > 0) {
            $packagePrice = $session->time_package_price_snapshot === null
                ? null
                : (string) $session->time_package_price_snapshot;

            if ($packagePrice !== null) {
                DB::table('gaming_session_bill_items')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'branch_id' => $branchId,
                    'session_id' => $session->id,
                    'bill_id' => $billId,
                    'service_item_id' => null,
                    'line_type' => 'package',
                    'description' => 'بسته زمانی: '.(string) $session->time_package_name_snapshot,
                    'quantity' => '1.0000',
                    'unit_price' => $packagePrice,
                    'total_amount' => $packagePrice,
                    'currency' => $currency,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $overtime = Decimal::subtract($timeAmount, $packagePrice);
                if (Decimal::compare($overtime, '0') > 0) {
                    DB::table('gaming_session_bill_items')->insert([
                        'tenant_id' => $tenantId,
                        'workspace_id' => $workspaceId,
                        'branch_id' => $branchId,
                        'session_id' => $session->id,
                        'bill_id' => $billId,
                        'service_item_id' => null,
                        'line_type' => 'overtime',
                        'description' => 'مصرف مازاد بر بسته زمانی',
                        'quantity' => '1.0000',
                        'unit_price' => $overtime,
                        'total_amount' => $overtime,
                        'currency' => $currency,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } else {
                DB::table('gaming_session_bill_items')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'branch_id' => $branchId,
                    'session_id' => $session->id,
                    'bill_id' => $billId,
                    'service_item_id' => null,
                    'line_type' => 'time',
                    'description' => 'محاسبه زمان نشست',
                    'quantity' => '1.0000',
                    'unit_price' => $timeAmount,
                    'total_amount' => $timeAmount,
                    'currency' => $currency,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach ($serviceLines as $serviceLine) {
            DB::table('gaming_session_bill_items')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'branch_id' => $branchId,
                'session_id' => $session->id,
                'bill_id' => $billId,
                'service_item_id' => $serviceLine->id,
                'line_type' => 'service',
                'description' => $serviceLine->service_name_snapshot.' · '.$serviceLine->unit_name_snapshot,
                'quantity' => $serviceLine->quantity,
                'unit_price' => $serviceLine->unit_price,
                'total_amount' => $serviceLine->total_amount,
                'currency' => $serviceLine->currency,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $billId;
    }

    public function endSession(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        int $expectedRevision,
        string $idempotencyKey,
        ?array $matchResult = null,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $expectedRevision,
            $idempotencyKey,
            $matchResult,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $matchResult = $matchResult === null ? null : [
                'winner_name' => trim((string) ($matchResult['winner_name'] ?? '')),
                'loser_name' => trim((string) ($matchResult['loser_name'] ?? '')),
            ];
            $payload = [
                'actor_id' => $actor->getKey(),
                'session_id' => $sessionId,
                'expected_revision' => $expectedRevision,
            ];
            if ($matchResult !== null) {
                $payload['match_result'] = $matchResult;
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('gaming_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)
                    || $existingEvent->to_status !== 'completed') {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای درخواست متفاوتی استفاده شده است.',
                    ]);
                }

                return;
            }

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);

            if ($session->status !== 'active' || (int) $session->revision !== $expectedRevision) {
                abort(409, 'نشست توسط کاربر دیگری تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.');
            }

            // Session start acquires a linked reservation before the station.
            // End must use the same reservation -> station lock order.
            $reservation = null;
            if ($session->reservation_id !== null && $session->waitlist_entry_id !== null) {
                throw ValidationException::withMessages([
                    'session' => 'نشست نمی‌تواند هم‌زمان به رزرو و صف انتظار متصل باشد.',
                ]);
            }

            $reservation = null;
            if ($session->reservation_id !== null) {
                $reservation = DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $session->reservation_id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $reservation
                    || $reservation->status !== 'in_session'
                    || (int) $reservation->station_id !== (int) $session->station_id
                ) {
                    throw ValidationException::withMessages([
                        'reservation_id' => 'رزرو متصل به نشست با وضعیت و ایستگاه فعال سازگار نیست.',
                    ]);
                }
            }

            $waitlistEntry = null;
            if ($session->waitlist_entry_id !== null) {
                $waitlistEntry = DB::table('gaming_waitlist_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $session->waitlist_entry_id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $waitlistEntry
                    || $waitlistEntry->status !== 'in_session'
                    || (int) $waitlistEntry->station_id !== (int) $session->station_id
                ) {
                    throw ValidationException::withMessages([
                        'waitlist_entry_id' => 'نوبت متصل به نشست با وضعیت و ایستگاه فعال سازگار نیست.',
                    ]);
                }
            }

            // Match session start and waitlist assignment lock order: source row -> station.
            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $session->station_id)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            if ((int) $session->active_station_key !== (int) $station->id) {
                throw ValidationException::withMessages([
                    'station_id' => 'ارتباط نشست فعال با ایستگاه معتبر نیست.',
                ]);
            }

            if ($station->status !== 'busy') {
                throw ValidationException::withMessages([
                    'station_id' => 'وضعیت ایستگاه با نشست فعال سازگار نیست.',
                ]);
            }

            $requiresMatchResult = in_array($station->device_type, ['billiard', 'playstation'], true);
            if ($requiresMatchResult) {
                if (! $matchResult
                    || $matchResult['winner_name'] === ''
                    || $matchResult['loser_name'] === '') {
                    throw ValidationException::withMessages([
                        'winner_name' => 'برای پایان این نشست، نام برنده و بازنده را ثبت کنید.',
                        'loser_name' => 'ثبت نام برنده و بازنده الزامی است.',
                    ]);
                }

                if (mb_strtolower($matchResult['winner_name'], 'UTF-8') === mb_strtolower($matchResult['loser_name'], 'UTF-8')) {
                    throw ValidationException::withMessages([
                        'loser_name' => 'نام برنده و بازنده باید متفاوت باشد.',
                    ]);
                }
            } elseif ($matchResult !== null) {
                throw ValidationException::withMessages([
                    'winner_name' => 'ثبت نتیجه مسابقه فقط برای میز بیلیارد و پلی‌استیشن مجاز است.',
                ]);
            }

            $endedAt = now();
            $currencySettings = $this->currencySettings($tenant, $workspace, (string) $session->currency_snapshot);
            $startedAt = CarbonImmutable::parse((string) $session->started_at, config('app.timezone'));
            $duration = max(0, $endedAt->getTimestamp() - $startedAt->getTimestamp());
            $chargeAmount = null;
            if ($session->time_package_id !== null
                && $session->time_package_minutes_snapshot !== null
                && $session->time_package_price_snapshot !== null) {
                $includedSeconds = max(60, (int) $session->time_package_minutes_snapshot * 60);
                $chargeAmount = (string) $session->time_package_price_snapshot;
                $overtimeSeconds = max(0, $duration - $includedSeconds);

                if ($overtimeSeconds > 0) {
                    $unitSeconds = max(60, (int) $session->billing_unit_minutes_snapshot * 60);
                    $overtimeAmount = $this->prorateCurrencyAmount(
                        (string) $session->rate_snapshot,
                        $overtimeSeconds,
                        $unitSeconds,
                        $currencySettings,
                    );
                    $chargeAmount = Decimal::add($chargeAmount, $overtimeAmount);
                }
            } elseif ($session->rate_snapshot !== null
                && $session->billing_unit_minutes_snapshot !== null) {
                $unitSeconds = max(60, (int) $session->billing_unit_minutes_snapshot * 60);
                $chargeAmount = $this->prorateCurrencyAmount(
                    (string) $session->rate_snapshot,
                    $duration,
                    $unitSeconds,
                    $currencySettings,
                );
            }

            if ($chargeAmount !== null) {
                $chargeAmount = $this->normalizeCurrencyAmount($chargeAmount, $currencySettings);
            }

            if ($requiresMatchResult && ! Schema::hasTable('gaming_session_results')) {
                throw ValidationException::withMessages([
                    'match_result' => 'ثبت نتیجه مسابقه تا زمان آماده‌سازی ساختار ثبت نتایج در دسترس نیست.',
                ]);
            }

            if ($requiresMatchResult) {
                $resultId = (int) DB::table('gaming_session_results')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->id,
                    'session_id' => $session->id,
                    'winner_name' => $matchResult['winner_name'],
                    'loser_name' => $matchResult['loser_name'],
                    'recorded_by' => $actor->getKey(),
                    'recorded_at' => $endedAt,
                    'created_at' => $endedAt,
                    'updated_at' => $endedAt,
                ]);

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $actor,
                    'gaming.session.result_recorded',
                    $resultId,
                    [
                        'branch_id' => (int) $branch->id,
                        'session_id' => (int) $session->id,
                    ],
                );
            }

            DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $session->id)
                ->update([
                    'status' => 'completed',
                    'active_station_key' => null,
                    'revision' => (int) $session->revision + 1,
                    'end_idempotency_key' => $idempotencyKey,
                    'end_payload_hash' => $payloadHash,
                    'ended_at' => $endedAt,
                    'duration_seconds' => $duration,
                    'charge_amount' => $chargeAmount,
                    'updated_at' => $endedAt,
                ]);

            $this->createSessionBill(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $session,
                $chargeAmount,
            );

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => 'available',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $endedAt,
                ]);

            if ($reservation !== null) {
                DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservation->id)
                    ->update(['status' => 'completed', 'revision' => DB::raw('revision + 1'), 'updated_at' => $endedAt]);

                $reservationEventKey = hash('sha256', 'gaming.reservation.session-ended:'.$session->id);
                $reservationHash = hash('sha256', json_encode([
                    'session_id' => (int) $session->id,
                    'reservation_id' => (int) $reservation->id,
                    'status' => 'completed',
                ], JSON_THROW_ON_ERROR));
                $this->recordReservationEvent(
                    $tenant->getKey(), $workspace->getKey(), $branch->id,
                    (int) $reservation->id, $actor, 'in_session', 'completed',
                    (int) $station->id, null, $reservationEventKey, $reservationHash,
                );
            }

            if ($waitlistEntry !== null) {
                DB::table('gaming_waitlist_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $waitlistEntry->id)
                    ->update([
                        'status' => 'completed',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => $endedAt,
                    ]);

                $waitlistEventKey = hash('sha256', 'gaming.waitlist.session-ended:'.$session->id);
                $waitlistHash = hash('sha256', json_encode([
                    'session_id' => (int) $session->id,
                    'entry_id' => (int) $waitlistEntry->id,
                ], JSON_THROW_ON_ERROR));
                $this->recordWaitlistEvent(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $branch->id,
                    (int) $waitlistEntry->id,
                    $actor,
                    'in_session',
                    'completed',
                    (int) $session->station_id,
                    null,
                    $waitlistEventKey,
                    $waitlistHash,
                );
            }

            DB::table('gaming_session_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $session->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => 'active',
                'to_status' => 'completed',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => null,
                'occurred_at' => $endedAt,
                'created_at' => $endedAt,
                'updated_at' => $endedAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.session.ended',
                (int) $session->id,
                ['branch_id' => (int) $branch->id, 'duration_seconds' => $duration],
            );
        });
    }

    public function settleSession(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        ?int $financialAccountId,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $financialAccountId,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $incomeCategoryId = $this->resolveRentIncomeCategoryId($workspace);
            $this->assertIdempotencyKey($idempotencyKey);

            // Give the full-settlement operation its own stable idempotency namespace.
            // A retry after the bill reaches zero must return its original ledger entry
            // instead of trying to submit a new zero-amount payment.
            $settlementPaymentKey = hash(
                'sha256',
                'gaming.session.settlement:'.$tenant->getKey().':'.$workspace->getKey().':'.$idempotencyKey,
            );

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);
            if ($session->status !== 'completed') {
                throw ValidationException::withMessages([
                    'session' => 'فقط نشست پایان‌یافته قابل تسویه است.',
                ]);
            }

            $bill = DB::table('gaming_session_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($bill, 404);

            $existingPayment = DB::table('gaming_session_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $settlementPaymentKey)
                ->lockForUpdate()
                ->first();

            if ($existingPayment) {
                $existingAccountSharedId = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $existingPayment->financial_account_id)
                    ->value('shared_account_id');
                if (
                    (int) $existingPayment->branch_id !== (int) $branch->id
                    || (int) $existingPayment->session_id !== $sessionId
                    || (int) $existingPayment->bill_id !== (int) $bill->id
                    || ($financialAccountId !== null
                        && (int) $existingPayment->financial_account_id !== $financialAccountId
                        && (int) ($existingAccountSharedId ?? 0) !== $financialAccountId)
                    || (int) $existingPayment->category_id !== $incomeCategoryId
                    || (int) $existingPayment->created_by !== (int) $actor->getKey()
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای تسویه یا پرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingPayment->ledger_entry_id;
            }

            $remaining = Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount);
            if (Decimal::compare($remaining, '0') <= 0) {
                throw ValidationException::withMessages([
                    'bill' => 'این فاکتور قبلاً تسویه شده و مانده قابل پرداخت ندارد.',
                ]);
            }

            return $this->paySessionBill(
                $workspaceId,
                $branchId,
                $sessionId,
                (int) $bill->id,
                $actor,
                $financialAccountId,
                $remaining,
                $settlementPaymentKey,
            );
        });
    }

    public function paySessionBill(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        int $billId,
        User $actor,
        ?int $financialAccountId,
        string $amount,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $billId,
            $actor,
            $financialAccountId,
            $amount,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $role = $this->assertGamingPaymentPermission($workspace->getKey(), $tenant->getKey(), $actor);
            $canManageFinance = $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey());
            $incomeCategoryId = $this->resolveRentIncomeCategoryId($workspace);
            $this->assertIdempotencyKey($idempotencyKey);

            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $amount)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت باید معتبر باشد.',
                ]);
            }

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();
            abort_unless($session, 404);

            if ($session->status !== 'completed') {
                throw ValidationException::withMessages([
                    'session' => 'فقط نشست پایان‌یافته قابل پرداخت است.',
                ]);
            }

            $bill = DB::table('gaming_session_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $sessionId)
                ->where('id', $billId)
                ->lockForUpdate()
                ->first();
            abort_unless($bill, 404);

            $currencySettings = $this->currencySettings($tenant, $workspace, (string) $bill->currency);
            $amount = $this->normalizeCurrencyAmount($amount, $currencySettings);
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $paymentPayload = [
                'actor_id' => $actor->getKey(),
                'session_id' => $sessionId,
                'bill_id' => $billId,
                'amount' => $amount,
                'currency' => $bill->currency,
            ];
            if ($canManageFinance) {
                $paymentPayload['financial_account_id'] = $financialAccountId;
                $paymentPayload['category_id'] = $incomeCategoryId;
            } else {
                $paymentPayload['payment_mode'] = 'operator-configured-destination';
            }
            $payloadHash = hash('sha256', json_encode(
                $paymentPayload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));

            $existing = DB::table('gaming_session_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)
                    || (int) $existing->session_id !== $sessionId
                    || (int) $existing->bill_id !== $billId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای پرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->ledger_entry_id;
            }

            if ($canManageFinance) {
                $destination = $this->resolveBusinessPaymentDestination(
                    $workspace,
                    (int) $branch->id,
                    $actor,
                    $financialAccountId,
                    (string) $bill->currency,
                );
                $financialAccountId = $destination['account_id'];
            } else {
                $destination = $this->resolveOperatorPaymentDestination(
                    $workspace,
                    (int) $branch->id,
                    (string) $bill->currency,
                );
                $financialAccountId = $destination['account_id'];
            }

            if (! $financialAccountId || ! $incomeCategoryId) {
                throw ValidationException::withMessages([
                    'payment_configuration' => 'حساب دریافت وجه و دسته درآمد باید توسط مالک پیکربندی شوند.',
                ]);
            }

            if (! in_array($bill->status, ['open', 'partial'], true)) {
                throw ValidationException::withMessages([
                    'bill' => 'این فاکتور مانده قابل پرداخت ندارد.',
                ]);
            }

            $remaining = Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount);
            if (Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت نمی‌تواند از مانده فاکتور بیشتر باشد.',
                ]);
            }

            $transactionData = [
                'type' => 'income',
                'amount' => $amount,
                'currency' => $bill->currency,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'branch_id' => $branch->id,
                'description' => 'پرداخت فاکتور گیم‌نت '.$bill->bill_number,
                'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'gaming.session.bill.payment:'.$tenant->getKey().':'.$workspace->getKey().':'.$idempotencyKey),
            ];
            $entry = $canManageFinance
                ? $this->financialTransactions->execute($workspace, $actor, $transactionData)
                : $this->financialTransactions->executeForGamingPayment($workspace, $actor, $transactionData);

            DB::table('gaming_session_payments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $sessionId,
                'bill_id' => $billId,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $amount,
                'currency' => $bill->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $paidAmount = Decimal::add((string) $bill->paid_amount, $amount);
            $newStatus = Decimal::compare($paidAmount, (string) $bill->total_amount) === 0
                ? 'settled'
                : 'partial';

            DB::table('gaming_session_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $sessionId)
                ->where('id', $billId)
                ->update([
                    'paid_amount' => $paidAmount,
                    'status' => $newStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.session.bill_paid', $billId, [
                'branch_id' => (int) $branch->id,
                'session_id' => $sessionId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $amount,
                'currency' => $bill->currency,
                'status' => $newStatus,
            ]);

            return (int) $entry->getKey();
        });
    }

    private function sessionPayload(object $session, int $now, bool $canViewFinance): array
    {
        $startedAt = strtotime((string) $session->started_at);
        $elapsed = $session->status === 'active'
            ? max(0, $now - $startedAt)
            : (int) ($session->duration_seconds ?? 0);

        return [
            'id' => (int) $session->id,
            'stationId' => (int) $session->station_id,
            'reservationId' => $session->reservation_id === null ? null : (int) $session->reservation_id,
            'waitlistEntryId' => $session->waitlist_entry_id === null ? null : (int) $session->waitlist_entry_id,
            'status' => $session->status,
            'revision' => (int) $session->revision,
            'startedAt' => CarbonImmutable::parse((string) $session->started_at, config('app.timezone'))
                ->utc()
                ->toIso8601String(),
            'endedAt' => $session->ended_at === null
                ? null
                : CarbonImmutable::parse((string) $session->ended_at, config('app.timezone'))
                    ->utc()
                    ->toIso8601String(),
            'elapsedSeconds' => $elapsed,
            'durationSeconds' => $session->duration_seconds === null
                ? null
                : (int) $session->duration_seconds,
            'tariffId' => $session->tariff_id === null ? null : (int) $session->tariff_id,
            'chargeAmount' => ! $canViewFinance || $session->charge_amount === null ? null : (string) $session->charge_amount,
            'currency' => $canViewFinance ? $session->currency_snapshot : null,
            'billing' => ! $canViewFinance ? null : [
                'rateAmount' => $session->rate_snapshot === null ? null : (string) $session->rate_snapshot,
                'billingUnitMinutes' => $session->billing_unit_minutes_snapshot === null ? null : (int) $session->billing_unit_minutes_snapshot,
                'minimumUnits' => $session->minimum_units_snapshot === null ? null : (int) $session->minimum_units_snapshot,
                'packageMinutes' => $session->time_package_minutes_snapshot === null ? null : (int) $session->time_package_minutes_snapshot,
                'packagePrice' => $session->time_package_price_snapshot === null ? null : (string) $session->time_package_price_snapshot,
            ],
        ];
    }

    private function assertIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }
    }

    private function recordReservationEvent(
        int $tenantId, int $workspaceId, int $branchId, int $reservationId, User $actor,
        ?string $fromStatus, string $toStatus, ?int $stationId, ?string $reason, string $key, string $hash,
    ): void {
        DB::table('gaming_reservation_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'branch_id' => $branchId,
            'reservation_id' => $reservationId, 'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'station_id' => $stationId,
            'reason' => $reason, 'idempotency_key' => $key, 'payload_hash' => $hash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function recordWaitlistEvent(
        int $tenantId, int $workspaceId, int $branchId, int $entryId, User $actor,
        ?string $fromStatus, string $toStatus, ?int $stationId, ?string $reason, string $key, string $hash,
    ): void {
        DB::table('gaming_waitlist_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'branch_id' => $branchId,
            'entry_id' => $entryId, 'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'station_id' => $stationId,
            'reason' => $reason, 'idempotency_key' => $key, 'payload_hash' => $hash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function reservationsData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $branchManager = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->exists();
        $organizationManager = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $branch->organization_id)
            ->exists();
        $canManage = $this->permissions->allows((string) $workspaceRole, 'gaming.manage', (int) $workspace->getKey())
            || $branchManager
            || $organizationManager;

        $reservations = DB::table('gaming_reservations')
            ->where('gaming_reservations.tenant_id', $tenant->getKey())
            ->where('gaming_reservations.workspace_id', $workspace->getKey())
            ->where('gaming_reservations.branch_id', $branch->id)
            ->leftJoin('gaming_stations', function ($join): void {
                $join->on('gaming_stations.id', '=', 'gaming_reservations.station_id')
                    ->on('gaming_stations.tenant_id', '=', 'gaming_reservations.tenant_id')
                    ->on('gaming_stations.workspace_id', '=', 'gaming_reservations.workspace_id')
                    ->on('gaming_stations.branch_id', '=', 'gaming_reservations.branch_id');
            })
            ->orderBy('gaming_reservations.starts_at')
            ->limit(200)
            ->get([
                'gaming_reservations.id',
                'gaming_reservations.guest_name',
                'gaming_reservations.contact',
                'gaming_reservations.device_type',
                'gaming_reservations.party_size',
                'gaming_reservations.starts_at',
                'gaming_reservations.ends_at',
                'gaming_reservations.status',
                'gaming_reservations.revision',
                'gaming_reservations.preferred_station_id',
                'gaming_reservations.station_id',
                'gaming_stations.code as station_code',
                'gaming_stations.name as station_name',
            ]);

        $reservationEvents = DB::table('gaming_reservation_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.reservation_id', $reservations->pluck('id'))
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.reservation_id',
                'events.from_status',
                'events.to_status',
                'events.station_id',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('reservation_id');

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $currency,
            ],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'timezone' => $timezone ?: config('app.timezone'),
            'canManage' => $canManage,
            'stations' => DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'device_type', 'capacity', 'status']),
            'tariffs' => DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->orderBy('device_type')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'device_type', 'rate_amount', 'currency', 'billing_unit_minutes', 'minimum_units']),
            'reservations' => $reservations->map(fn (object $reservation): array => [
                ...(array) $reservation,
                'events' => $reservationEvents->get($reservation->id, collect())->map(fn (object $event): array => [
                    'id' => (int) $event->id,
                    'fromStatus' => $event->from_status,
                    'toStatus' => $event->to_status,
                    'stationId' => $event->station_id === null ? null : (int) $event->station_id,
                    'reason' => $event->reason,
                    'actorName' => $event->actor_name,
                    'occurredAt' => $event->occurred_at,
                ])->values(),
            ])->values(),
        ];
    }

    public function waitlistData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $branchManager = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->exists();
        $organizationManager = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $branch->organization_id)
            ->exists();
        $canManage = $this->permissions->allows((string) $workspaceRole, 'gaming.manage', (int) $workspace->getKey())
            || $branchManager
            || $organizationManager;

        $entries = DB::table('gaming_waitlist_entries')
            ->where('gaming_waitlist_entries.tenant_id', $tenant->getKey())
            ->where('gaming_waitlist_entries.workspace_id', $workspace->getKey())
            ->where('gaming_waitlist_entries.branch_id', $branch->id)
            ->leftJoin('gaming_stations', function ($join): void {
                $join->on('gaming_stations.id', '=', 'gaming_waitlist_entries.station_id')
                    ->on('gaming_stations.tenant_id', '=', 'gaming_waitlist_entries.tenant_id')
                    ->on('gaming_stations.workspace_id', '=', 'gaming_waitlist_entries.workspace_id')
                    ->on('gaming_stations.branch_id', '=', 'gaming_waitlist_entries.branch_id');
            })
            ->orderBy('gaming_waitlist_entries.joined_at')
            ->limit(200)
            ->get([
                'gaming_waitlist_entries.id',
                'gaming_waitlist_entries.guest_name',
                'gaming_waitlist_entries.contact',
                'gaming_waitlist_entries.device_type',
                'gaming_waitlist_entries.party_size',
                'gaming_waitlist_entries.status',
                'gaming_waitlist_entries.revision',
                'gaming_waitlist_entries.joined_at',
                'gaming_waitlist_entries.station_id',
                'gaming_stations.code as station_code',
                'gaming_stations.name as station_name',
            ]);

        $waitlistEvents = DB::table('gaming_waitlist_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.entry_id', $entries->pluck('id'))
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.entry_id',
                'events.from_status',
                'events.to_status',
                'events.station_id',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('entry_id');

        $nowTimestamp = now()->getTimestamp();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'timezone' => $timezone ?: config('app.timezone'),
            'canManage' => $canManage,
            'stations' => DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'device_type', 'capacity', 'status']),
            'tariffs' => DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->orderBy('device_type')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'device_type', 'rate_amount', 'currency', 'billing_unit_minutes', 'minimum_units']),
            'entries' => $entries->map(function (object $entry) use ($waitlistEvents, $nowTimestamp): array {
                $entryEvents = $waitlistEvents->get($entry->id, collect());
                $queueIsActive = in_array($entry->status, ['waiting', 'ready', 'assigned'], true);
                $stoppedEvent = $queueIsActive
                    ? null
                    : $entryEvents->last(static fn (object $event): bool => $event->to_status === $entry->status);
                $endedAt = $queueIsActive
                    ? $nowTimestamp
                    : ($stoppedEvent === null
                        ? strtotime((string) $entry->joined_at)
                        : strtotime((string) $stoppedEvent->occurred_at));

                return [
                    ...(array) $entry,
                    'elapsed_seconds' => max(0, $endedAt - strtotime((string) $entry->joined_at)),
                    'events' => $entryEvents->map(fn (object $event): array => [
                        'id' => (int) $event->id,
                        'fromStatus' => $event->from_status,
                        'toStatus' => $event->to_status,
                        'stationId' => $event->station_id === null ? null : (int) $event->station_id,
                        'reason' => $event->reason,
                        'actorName' => $event->actor_name,
                        'occurredAt' => $event->occurred_at,
                    ])->values(),
                ];
            })->values(),
        ];
    }

    /**
     * Return a bounded, branch-scoped station availability snapshot for one booking window.
     * This method never creates reservations, starts sessions, or holds a station.
     *
     * @return array<string, mixed>
     */
    public function stationAvailability(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $startsAt,
        string $endsAt,
        string $deviceType,
        int $partySize,
        int $limit = 20,
    ): array {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $timezone = $timezone !== '' ? $timezone : (string) config('app.timezone');

        try {
            $start = CarbonImmutable::parse($startsAt, $timezone)->utc();
            $end = CarbonImmutable::parse($endsAt, $timezone)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان باید تاریخ‌وساعت معتبر باشند.',
            ]);
        }

        $deviceType = strtolower(trim($deviceType));
        $durationMinutes = $start->diffInMinutes($end);
        if ($end->lessThanOrEqualTo($start)
            || $durationMinutes > 1440
            || $start->lessThanOrEqualTo(now()->utc())
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
            || $partySize < 1
            || $partySize > 50
            || $limit < 1
            || $limit > 50) {
            throw ValidationException::withMessages([
                'availability' => 'بازه ایستگاه باید در آینده، مثبت و حداکثر ۲۴ ساعت باشد؛ نوع دستگاه، تعداد نفرات و محدودیت نتیجه نیز باید معتبر باشند.',
            ]);
        }

        $stations = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('device_type', $deviceType)
            ->where('capacity', '>=', $partySize)
            ->where('status', 'available')
            ->orderBy('code')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'device_type', 'capacity']);

        $candidateIds = $stations
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $activeSessionStationIds = $candidateIds === []
            ? collect()
            : DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('station_id', $candidateIds)
                ->where('status', 'active')
                ->pluck('station_id')
                ->map(static fn ($id): int => (int) $id);

        $assignedWaitlistStationIds = $candidateIds === []
            ? collect()
            : DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('station_id', $candidateIds)
                ->where('status', 'assigned')
                ->pluck('station_id')
                ->map(static fn ($id): int => (int) $id);

        $overlappingReservationStationIds = $candidateIds === []
            ? collect()
            : DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('station_id', $candidateIds)
                ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                ->where('starts_at', '<', $end->toDateTimeString())
                ->where('ends_at', '>', $start->toDateTimeString())
                ->pluck('station_id')
                ->map(static fn ($id): int => (int) $id);

        $blockedStationIds = $activeSessionStationIds
            ->merge($assignedWaitlistStationIds)
            ->merge($overlappingReservationStationIds)
            ->unique()
            ->flip();

        $available = $stations
            ->reject(static fn (object $station): bool => isset($blockedStationIds[(int) $station->id]))
            ->values();
        $total = $available->count();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 160, 'UTF-8'),
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
            'timezone' => $timezone,
            'device_type' => $deviceType,
            'party_size' => $partySize,
            'total_available_stations' => $total,
            'returned_stations' => min($limit, $total),
            'truncated' => $total > $limit,
            'stations' => $available->take($limit)->map(static fn (object $station): array => [
                'selector_id' => (int) $station->id,
                'station_id' => (int) $station->id,
                'code' => mb_substr((string) $station->code, 0, 40, 'UTF-8'),
                'name' => mb_substr((string) $station->name, 0, 120, 'UTF-8'),
                'device_type' => mb_substr((string) $station->device_type, 0, 40, 'UTF-8'),
                'capacity' => max(0, (int) $station->capacity),
            ])->values()->all(),
            'availability_is_snapshot' => true,
            'notice' => 'این نتیجه فقط snapshot ظرفیت است؛ هنگام تأیید رزرو، وضعیت ایستگاه، نشست فعال، صف تخصیص‌یافته و رزروهای هم‌پوشان دوباره در سرویس اصلی بررسی می‌شوند و این ابزار ایستگاه را رزرو یا قفل نمی‌کند.',
            'privacy' => 'Player names, contact details, reservation identifiers, session records and payment data are never returned.',
        ];
    }

    public function createReservation(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $key = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($key);
            $guestName = trim((string) $data['guest_name']);
            $contact = trim((string) ($data['contact'] ?? ''));
            $deviceType = strtolower(trim((string) $data['device_type']));
            $partySize = (int) $data['party_size'];
            $durationMinutes = (int) $data['duration_minutes'];
            $preferredStationId = isset($data['preferred_station_id']) ? (int) $data['preferred_station_id'] : null;
            $timezone = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->value('timezone');
            $startsAt = CarbonImmutable::parse((string) $data['starts_at'], $timezone ?: config('app.timezone'))->utc();
            $endsAt = $startsAt->addMinutes($durationMinutes);

            if ($guestName === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || $partySize < 1 || $partySize > 50
                || $durationMinutes < 1 || $durationMinutes > 1440
                || $startsAt->lessThanOrEqualTo(now()->utc())
                || $startsAt->greaterThan(now()->utc()->addMonths(6))) {
                throw ValidationException::withMessages(['reservation' => 'مشخصات مهمان، دستگاه، ظرفیت یا زمان رزرو معتبر نیست.']);
            }

            if ($preferredStationId !== null) {
                $preferredStation = DB::table('gaming_stations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)->where('id', $preferredStationId)->first();
                if (! $preferredStation || $preferredStation->device_type !== $deviceType
                    || (int) $preferredStation->capacity < $partySize) {
                    throw ValidationException::withMessages(['preferred_station_id' => 'ایستگاه ترجیحی با نوع دستگاه یا تعداد نفرات سازگار نیست.']);
                }
            }

            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'guest_name' => $guestName, 'contact' => $contact,
                'device_type' => $deviceType, 'party_size' => $partySize,
                'duration_minutes' => $durationMinutes, 'starts_at' => $startsAt->toISOString(),
                'preferred_station_id' => $preferredStationId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای رزرو دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('gaming_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'branch_id' => $branch->id,
                'preferred_station_id' => $preferredStationId, 'station_id' => null,
                'guest_name' => $guestName, 'contact' => $contact ?: null, 'device_type' => $deviceType,
                'party_size' => $partySize, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'status' => 'pending', 'revision' => 1, 'idempotency_key' => $key, 'payload_hash' => $hash,
                'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $id, $actor,
                null, 'pending', null, null, $key, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.reservation.created', $id, [
                'branch_id' => (int) $branch->id,
                'device_type' => $deviceType, 'party_size' => $partySize,
                'starts_at' => $startsAt->toIso8601String(), 'duration_minutes' => $durationMinutes,
            ]);

            return $id;
        });
    }

    public function confirmReservation(
        int $workspaceId, int $branchId, int $reservationId, User $actor,
        int $expectedRevision, int $stationId, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $stationId, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);
            $reservation = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)->lockForUpdate()->first();
            abort_unless($reservation, 404);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision, 'station_id' => $stationId, 'status' => 'confirmed',
            ], JSON_THROW_ON_ERROR));
            $event = DB::table('gaming_reservation_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($event) {
                if (! hash_equals((string) $event->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر رزرو دیگری استفاده شده است.']);
                }

                return;
            }
            if ($reservation->status !== 'pending' || (int) $reservation->revision !== $expectedRevision) {
                abort(409, 'رزرو توسط کاربر دیگری تغییر کرده یا قابل تأیید نیست.');
            }
            if ($reservation->preferred_station_id !== null && (int) $reservation->preferred_station_id !== $stationId) {
                throw ValidationException::withMessages(['station_id' => 'رزرو دارای ایستگاه ترجیحی متفاوت است.']);
            }
            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $stationId)->lockForUpdate()->first();
            if (! $station || $station->device_type !== $reservation->device_type
                || (int) $station->capacity < (int) $reservation->party_size
                || $station->status !== 'available') {
                throw ValidationException::withMessages(['station_id' => 'ایستگاه آزاد و سازگار با رزرو انتخاب نشده است.']);
            }
            $activeSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('station_id', $station->id)
                ->where('status', 'active')->exists();
            $assignedWaitlist = DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'assigned')
                ->exists();
            $overlap = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('station_id', $station->id)
                ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                ->where('starts_at', '<', $reservation->ends_at)
                ->where('ends_at', '>', $reservation->starts_at)
                ->exists();
            if ($activeSession || $overlap || $assignedWaitlist) {
                throw ValidationException::withMessages(['station_id' => 'ایستگاه در این بازه نشست فعال یا رزرو هم‌پوشان دارد.']);
            }
            DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)
                ->update(['station_id' => $stationId, 'status' => 'confirmed', 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $reservationId, $actor,
                'pending', 'confirmed', $stationId, null, $idempotencyKey, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.reservation.confirmed', $reservationId, [
                'branch_id' => (int) $branch->id,
                'station_id' => $stationId,
            ]);
        });
    }

    public function transitionReservation(
        int $workspaceId, int $branchId, int $reservationId, User $actor,
        int $expectedRevision, string $nextStatus, ?string $reason, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $nextStatus, $reason, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);
            $reservation = DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)->lockForUpdate()->first();
            abort_unless($reservation, 404);
            $reason = trim((string) $reason);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision, 'next_status' => $nextStatus, 'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $event = DB::table('gaming_reservation_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($event) {
                if (! hash_equals((string) $event->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر دیگری استفاده شده است.']);
                }

                return;
            }
            if ((int) $reservation->revision !== $expectedRevision) {
                abort(409, 'رزرو توسط کاربر دیگری تغییر کرده است.');
            }
            $allowed = match ($reservation->status) {
                'pending' => ['cancelled'],
                'confirmed' => ['arrived', 'cancelled', 'no_show'],
                'arrived' => ['cancelled'],
                default => [],
            };
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت رزرو مجاز نیست.']);
            }
            if (in_array($nextStatus, ['cancelled', 'no_show'], true) && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'برای لغو یا عدم حضور، ثبت دلیل الزامی است.']);
            }
            if ($nextStatus === 'arrived' && (
                $reservation->starts_at > now() || $reservation->ends_at <= now()
            )) {
                throw ValidationException::withMessages(['reservation' => 'ثبت حضور فقط در بازه رزرو ممکن است.']);
            }
            if ($nextStatus === 'no_show' && $reservation->ends_at > now()) {
                throw ValidationException::withMessages(['reservation' => 'عدم حضور فقط پس از پایان بازه رزرو ثبت می‌شود.']);
            }
            DB::table('gaming_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)
                ->update(['status' => $nextStatus, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $reservationId, $actor,
                $reservation->status, $nextStatus, $reservation->station_id, $reason ?: null, $idempotencyKey, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.reservation.status_changed', $reservationId, [
                'branch_id' => (int) $branch->id,
                'from' => $reservation->status, 'to' => $nextStatus, 'station_id' => $reservation->station_id,
            ]);
        });
    }

    public function createWaitlistEntry(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $key = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($key);
            $guest = trim((string) $data['guest_name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $partySize = (int) $data['party_size'];
            $contact = trim((string) ($data['contact'] ?? ''));
            if ($guest === '' || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || $partySize < 1 || $partySize > 50) {
                throw ValidationException::withMessages(['waitlist' => 'مشخصات مهمان و نوع دستگاه یا تعداد نفرات معتبر نیست.']);
            }
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'guest_name' => $guest, 'contact' => $contact,
                'device_type' => $deviceType, 'party_size' => $partySize,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای درخواست دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }
            $id = (int) DB::table('gaming_waitlist_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'branch_id' => $branch->id,
                'station_id' => null, 'guest_name' => $guest, 'contact' => $contact ?: null,
                'device_type' => $deviceType, 'party_size' => $partySize, 'status' => 'waiting',
                'revision' => 1, 'joined_at' => now(), 'idempotency_key' => $key, 'payload_hash' => $hash,
                'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordWaitlistEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $id, $actor,
                null, 'waiting', null, null, $key, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.waitlist.created', $id, [
                'branch_id' => (int) $branch->id,
                'device_type' => $deviceType, 'party_size' => $partySize,
            ]);

            return $id;
        });
    }

    public function transitionWaitlistEntry(
        int $workspaceId, int $branchId, int $entryId, User $actor,
        int $expectedRevision, string $nextStatus, ?int $stationId, ?string $reason, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $entryId, $actor, $expectedRevision, $nextStatus, $stationId, $reason, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);
            $entry = DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $entryId)->lockForUpdate()->first();
            abort_unless($entry, 404);
            $reason = trim((string) $reason);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'entry_id' => $entryId,
                'expected_revision' => $expectedRevision, 'next_status' => $nextStatus,
                'station_id' => $stationId, 'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('gaming_waitlist_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر دیگری استفاده شده است.']);
                }

                return;
            }
            if ((int) $entry->revision !== $expectedRevision) {
                abort(409, 'وضعیت صف انتظار توسط کاربر دیگری تغییر کرده است.');
            }
            $allowed = $entry->status === 'waiting' ? ['ready', 'cancelled']
                : ($entry->status === 'ready' ? ['assigned', 'cancelled'] : []);
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت صف انتظار مجاز نیست.']);
            }
            if ($nextStatus === 'cancelled' && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'برای لغو نوبت، دلیل الزامی است.']);
            }
            $station = null;
            if ($nextStatus === 'assigned') {
                if ($stationId === null) {
                    throw ValidationException::withMessages(['station_id' => 'برای تخصیص نوبت، ایستگاه لازم است.']);
                }
                $station = DB::table('gaming_stations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)->where('id', $stationId)->lockForUpdate()->first();
                if (! $station || $station->status !== 'available'
                    || $station->device_type !== $entry->device_type || (int) $station->capacity < (int) $entry->party_size) {
                    throw ValidationException::withMessages(['station_id' => 'ایستگاه آزاد و سازگار با نوبت انتخاب نشده است.']);
                }

                $activeSession = DB::table('gaming_sessions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('station_id', $station->id)
                    ->where('status', 'active')
                    ->exists();
                $reservedStation = DB::table('gaming_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('station_id', $station->id)
                    ->whereIn('status', ['confirmed', 'arrived', 'in_session'])
                    ->where('ends_at', '>', now()->utc())
                    ->exists();
                $otherAssignedEntry = DB::table('gaming_waitlist_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('station_id', $station->id)
                    ->where('status', 'assigned')
                    ->where('id', '!=', $entryId)
                    ->exists();

                if ($activeSession || $reservedStation || $otherAssignedEntry) {
                    throw ValidationException::withMessages([
                        'station_id' => 'ایستگاه نشست فعال یا رزرو فعلی/آینده دارد و قابل تخصیص به صف نیست.',
                    ]);
                }
            } elseif ($stationId !== null) {
                throw ValidationException::withMessages(['station_id' => 'ایستگاه فقط هنگام تخصیص قابل ارسال است.']);
            }
            DB::table('gaming_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $entryId)
                ->update([
                    'status' => $nextStatus, 'station_id' => $station?->id,
                    'revision' => DB::raw('revision + 1'), 'updated_at' => now(),
                ]);
            $this->recordWaitlistEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $entryId, $actor,
                $entry->status, $nextStatus, $station?->id, $reason ?: null, $idempotencyKey, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'gaming.waitlist.status_changed', $entryId, [
                'branch_id' => (int) $branch->id,
                'from' => $entry->status, 'to' => $nextStatus, 'station_id' => $station?->id,
            ]);
        });
    }
}
