<?php

namespace App\Services\Financial;

use App\Models\AuditEvent;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonalFinanceRecurringService
{
    private const CADENCES = ['weekly', 'biweekly', 'monthly', 'yearly'];

    private const TYPES = ['income', 'expense', 'transfer'];

    private const STATUSES = ['active', 'paused', 'cancelled', 'completed'];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly EnsureDefaultFinancialCategories $defaultCategories,
    ) {}

    private function context(User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        if (! $workspace->isPersonal() || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            abort(404);
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, $write);

        return [$tenant, $workspace];
    }

    private function idempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }
    }

    private function audit(Tenant $tenant, Workspace $workspace, User $actor, string $event, int $subjectId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $actor->getKey(),
            'event_key' => $event,
            'subject_type' => 'personal_finance_recurring_rule',
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function nextDate(string $date, string $cadence, string $timezone, string $anchorDate): string
    {
        $localDate = CarbonImmutable::parse($date, $timezone);
        $anchor = CarbonImmutable::parse($anchorDate, $timezone);

        $next = match ($cadence) {
            'weekly' => $localDate->addWeek(),
            'biweekly' => $localDate->addWeeks(2),
            'monthly' => $this->nextAnchoredMonth($localDate, $anchor),
            'yearly' => $this->nextAnchoredYear($localDate, $anchor),
            default => throw ValidationException::withMessages(['cadence' => 'تناوب انتخاب‌شده پشتیبانی نمی‌شود.']),
        };

        return $next->toDateString();
    }

    private function nextAnchoredMonth(CarbonImmutable $date, CarbonImmutable $anchor): CarbonImmutable
    {
        $targetMonth = $date->startOfMonth()->addMonthNoOverflow();
        $day = min($anchor->day, $targetMonth->endOfMonth()->day);

        return $targetMonth->setDay($day);
    }

    private function nextAnchoredYear(CarbonImmutable $date, CarbonImmutable $anchor): CarbonImmutable
    {
        $targetMonth = $date->setDate($date->year + 1, $anchor->month, 1);
        $day = min($anchor->day, $targetMonth->endOfMonth()->day);

        return $targetMonth->setDay($day);
    }

    private function rulePayload(object $rule): array
    {
        $preview = $rule->status === 'active' ? $rule->next_due_date : null;
        if ($preview !== null && $rule->end_date !== null && $preview > $rule->end_date) {
            $preview = null;
        }

        return [
            'id' => (int) $rule->id,
            'title' => $rule->title,
            'type' => $rule->type,
            'amount' => (string) $rule->amount,
            'currency' => $rule->currency,
            'cadence' => $rule->cadence,
            'startDate' => $rule->start_date,
            'nextDueDate' => $rule->next_due_date,
            'nextDuePreview' => $preview,
            'endDate' => $rule->end_date,
            'timezone' => $rule->timezone,
            'financialAccountId' => $rule->financial_account_id === null ? null : (int) $rule->financial_account_id,
            'destinationAccountId' => $rule->destination_account_id === null ? null : (int) $rule->destination_account_id,
            'categoryId' => $rule->category_id === null ? null : (int) $rule->category_id,
            'description' => $rule->description,
            'status' => $rule->status,
            'revision' => (int) $rule->revision,
            'createdAt' => $rule->created_at,
        ];
    }

    public function pageData(User $actor): array
    {
        [$tenant, $workspace] = $this->context($actor);
        if ($this->authorization->canManage($workspace, $tenant, $actor)) {
            $this->defaultCategories->execute($workspace);
        }

        $rules = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $occurrences = DB::table('personal_finance_recurring_occurrences as occurrences')
            ->join('personal_finance_recurring_rules as rules', function ($join): void {
                $join->on('rules.id', '=', 'occurrences.rule_id')
                    ->on('rules.tenant_id', '=', 'occurrences.tenant_id')
                    ->on('rules.workspace_id', '=', 'occurrences.workspace_id');
            })
            ->where('occurrences.tenant_id', $tenant->getKey())
            ->where('occurrences.workspace_id', $workspace->getKey())
            ->orderByDesc('occurrences.due_date')
            ->limit(100)
            ->get([
                'occurrences.id', 'occurrences.rule_id', 'occurrences.due_date',
                'occurrences.status', 'occurrences.revision', 'occurrences.reviewed_at',
                'occurrences.note', 'rules.title', 'rules.type', 'rules.amount', 'rules.currency',
            ])
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'ruleId' => (int) $item->rule_id,
                'title' => $item->title,
                'type' => $item->type,
                'amount' => (string) $item->amount,
                'currency' => $item->currency,
                'dueDate' => $item->due_date,
                'status' => $item->status,
                'revision' => (int) $item->revision,
                'reviewedAt' => $item->reviewed_at,
                'note' => $item->note,
            ])->values();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'type' => $workspace->type],
            'timezoneDefault' => config('app.timezone'),
            'rules' => $rules->map(fn (object $rule): array => $this->rulePayload($rule))->values(),
            'occurrences' => $occurrences,
            'financialAccounts' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('branch_id')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'type']),
            'categories' => FinancialCategory::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'icon', 'color', 'is_system']),
            'cadences' => self::CADENCES,
            'types' => self::TYPES,
            'automaticPostingEnabled' => false,
        ];
    }

    public function preview(User $actor, int $ruleId): array
    {
        [$tenant, $workspace] = $this->context($actor);
        $rule = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $ruleId)
            ->first();

        abort_unless($rule, 404);
        $nextDue = $rule->status === 'active' ? $rule->next_due_date : null;
        if ($nextDue !== null && $rule->end_date !== null && $nextDue > $rule->end_date) {
            $nextDue = null;
        }
        $following = $nextDue === null
            ? null
            : $this->nextDate($nextDue, $rule->cadence, $rule->timezone, $rule->start_date);
        if ($following !== null && $rule->end_date !== null && $following > $rule->end_date) {
            $following = null;
        }

        return [
            'rule' => $this->rulePayload($rule),
            'nextOccurrence' => $nextDue,
            'followingOccurrence' => $following,
            'timezone' => $rule->timezone,
            'mode' => 'reminder_only',
            'ledgerEntryCreated' => false,
            'automaticPaymentEnabled' => false,
        ];
    }

    public function create(User $actor, array $data): int
    {
        return DB::transaction(function () use ($actor, $data): int {
            [$tenant, $workspace] = $this->context($actor, true);

            $key = (string) $data['idempotency_key'];
            $this->idempotencyKey($key);
            $type = (string) $data['type'];
            $cadence = (string) $data['cadence'];
            $title = trim((string) $data['title']);
            $amount = trim((string) $data['amount']);
            $currency = strtoupper(trim((string) $data['currency']));
            $timezone = trim((string) $data['timezone']);
            $startDate = CarbonImmutable::parse((string) $data['start_date'])->toDateString();
            $endDate = isset($data['end_date']) && $data['end_date'] !== ''
                ? CarbonImmutable::parse((string) $data['end_date'])->toDateString()
                : null;
            $sourceId = isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null;
            $destinationId = isset($data['destination_account_id']) ? (int) $data['destination_account_id'] : null;
            $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;

            if ($title === ''
                || ! in_array($type, self::TYPES, true)
                || ! in_array($cadence, self::CADENCES, true)
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)
                || ($endDate !== null && $endDate < $startDate)) {
                throw ValidationException::withMessages(['rule' => 'مشخصات قاعده تکرارشونده معتبر نیست.']);
            }

            $accountIds = array_values(array_unique(array_filter([$sourceId, $destinationId])));
            $accounts = FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (count($accountIds) !== $accounts->count()) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده فعال یا متعلق به فضای شخصی نیست.']);
            }
            foreach ($accounts as $account) {
                if ($account->currency !== $currency || $account->branch_id !== null) {
                    throw ValidationException::withMessages(['currency' => 'ارز حساب باید با قاعده یکسان باشد و حساب شخصی باشد.']);
                }
            }

            $category = null;
            if ($type === 'transfer') {
                if ($sourceId === null || $destinationId === null || $sourceId === $destinationId || $categoryId !== null) {
                    throw ValidationException::withMessages(['type' => 'برای پیش‌نویس انتقال، دو حساب متفاوت و بدون دسته‌بندی لازم است.']);
                }
            } else {
                $category = FinancialCategory::query()
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->where('type', $type)
                    ->whereKey($categoryId)
                    ->lockForUpdate()
                    ->first();
                if ($sourceId === null || $destinationId !== null || ! $category) {
                    throw ValidationException::withMessages(['category_id' => 'حساب و دسته‌بندی هم‌نوع فعال لازم است.']);
                }
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'title' => $title, 'type' => $type, 'amount' => $amount,
                'currency' => $currency, 'cadence' => $cadence, 'start_date' => $startDate,
                'end_date' => $endDate, 'timezone' => $timezone, 'financial_account_id' => $sourceId,
                'destination_account_id' => $destinationId, 'category_id' => $categoryId,
                'description' => trim((string) ($data['description'] ?? '')),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای قاعده دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('personal_finance_recurring_rules')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'title' => $title, 'type' => $type, 'amount' => $amount, 'currency' => $currency,
                'cadence' => $cadence, 'start_date' => $startDate, 'next_due_date' => $startDate,
                'end_date' => $endDate, 'timezone' => $timezone,
                'financial_account_id' => $sourceId, 'destination_account_id' => $destinationId,
                'category_id' => $categoryId, 'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'status' => 'active', 'revision' => 1, 'idempotency_key' => $key,
                'payload_hash' => $payloadHash, 'created_by' => $actor->getKey(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->recordEvent($tenant->getKey(), $workspace->getKey(), $id, $actor,
                'created', null, 'active', null, $key, $payloadHash);
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.created', $id, [
                'type' => $type, 'cadence' => $cadence, 'next_due_date' => $startDate,
            ]);

            return $id;
        });
    }

    public function update(
        User $actor,
        int $ruleId,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($actor, $ruleId, $expectedRevision, $data): void {
            [$tenant, $workspace] = $this->context($actor, true);

            $key = (string) $data['idempotency_key'];
            $this->idempotencyKey($key);

            $rule = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->lockForUpdate()
                ->first();

            abort_unless($rule, 404);
            if ((int) $rule->revision !== $expectedRevision) {
                abort(409, 'قاعده تکرارشونده توسط کاربر دیگری تغییر کرده است.');
            }
            if (! in_array($rule->status, ['active', 'paused'], true)) {
                throw ValidationException::withMessages([
                    'rule' => 'قاعده لغوشده یا تکمیل‌شده قابل ویرایش نیست.',
                ]);
            }

            $title = trim((string) $data['title']);
            $type = (string) $data['type'];
            $amount = trim((string) $data['amount']);
            $currency = strtoupper(trim((string) $data['currency']));
            $cadence = (string) $data['cadence'];
            $startDate = CarbonImmutable::parse((string) $data['start_date'])->toDateString();
            $endDate = isset($data['end_date']) && $data['end_date'] !== ''
                ? CarbonImmutable::parse((string) $data['end_date'])->toDateString()
                : null;
            $timezone = trim((string) $data['timezone']);
            $sourceId = isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null;
            $destinationId = isset($data['destination_account_id']) ? (int) $data['destination_account_id'] : null;
            $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
            $description = trim((string) ($data['description'] ?? ''));

            if ($title === ''
                || ! in_array($type, self::TYPES, true)
                || ! in_array($cadence, self::CADENCES, true)
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)
                || ($endDate !== null && $endDate < $startDate)) {
                throw ValidationException::withMessages([
                    'rule' => 'مشخصات قاعده تکرارشونده معتبر نیست.',
                ]);
            }

            $startDateChanged = $startDate !== $rule->start_date;
            if ($startDateChanged) {
                $hasHistory = DB::table('personal_finance_recurring_occurrences')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('rule_id', $ruleId)
                    ->exists();

                if ($hasHistory) {
                    throw ValidationException::withMessages([
                        'start_date' => 'پس از ثبت سابقه اجرا، تاریخ شروع قاعده قابل تغییر نیست.',
                    ]);
                }
            }

            $nextDueDate = $startDateChanged ? $startDate : (string) $rule->next_due_date;
            if ($endDate !== null && $endDate < $nextDueDate) {
                throw ValidationException::withMessages([
                    'end_date' => 'تاریخ پایان نمی‌تواند قبل از موعد بعدی قاعده باشد.',
                ]);
            }

            $accountIds = array_values(array_unique(array_filter([$sourceId, $destinationId])));
            $accounts = FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (count($accountIds) !== $accounts->count()) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب انتخاب‌شده فعال یا متعلق به فضای شخصی نیست.',
                ]);
            }
            foreach ($accounts as $account) {
                if ($account->currency !== $currency || $account->branch_id !== null) {
                    throw ValidationException::withMessages([
                        'currency' => 'ارز حساب باید با قاعده یکسان باشد و حساب شخصی باشد.',
                    ]);
                }
            }

            if ($type === 'transfer') {
                if ($sourceId === null || $destinationId === null || $sourceId === $destinationId || $categoryId !== null) {
                    throw ValidationException::withMessages([
                        'type' => 'برای پیش‌نویس انتقال، دو حساب متفاوت و بدون دسته‌بندی لازم است.',
                    ]);
                }
            } else {
                $category = FinancialCategory::query()
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->where('type', $type)
                    ->whereKey($categoryId)
                    ->lockForUpdate()
                    ->first();

                if ($sourceId === null || $destinationId !== null || ! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => 'حساب و دسته‌بندی هم‌نوع فعال لازم است.',
                    ]);
                }
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'rule_id' => $ruleId,
                'title' => $title,
                'type' => $type,
                'amount' => $amount,
                'currency' => $currency,
                'cadence' => $cadence,
                'start_date' => $startDate,
                'next_due_date' => $nextDueDate,
                'end_date' => $endDate,
                'timezone' => $timezone,
                'financial_account_id' => $sourceId,
                'destination_account_id' => $destinationId,
                'category_id' => $categoryId,
                'description' => $description,
                'expected_revision' => $expectedRevision,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('personal_finance_recurring_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای ویرایش دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->update([
                    'title' => $title,
                    'type' => $type,
                    'amount' => $amount,
                    'currency' => $currency,
                    'cadence' => $cadence,
                    'start_date' => $startDate,
                    'next_due_date' => $nextDueDate,
                    'end_date' => $endDate,
                    'timezone' => $timezone,
                    'financial_account_id' => $sourceId,
                    'destination_account_id' => $destinationId,
                    'category_id' => $categoryId,
                    'description' => $description !== '' ? $description : null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $ruleId,
                $actor,
                'updated',
                $rule->status,
                $rule->status,
                $nextDueDate,
                $key,
                $payloadHash,
                null,
            );

            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.updated', $ruleId, [
                'revision' => $expectedRevision + 1,
                'cadence' => $cadence,
                'next_due_date' => $nextDueDate,
            ]);
        });
    }

    private function recordEvent(
        int $tenantId, int $workspaceId, int $ruleId, User $actor, string $eventKey,
        ?string $fromStatus, ?string $toStatus, ?string $dueDate, string $idempotencyKey, string $hash,
        ?string $reason = null,
    ): void {
        DB::table('personal_finance_recurring_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'rule_id' => $ruleId,
            'actor_user_id' => $actor->getKey(), 'event_key' => $eventKey,
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'due_date' => $dueDate,
            'reason' => $reason, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $hash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function updateStatus(
        User $actor, int $ruleId, int $expectedRevision, string $nextStatus,
        string $idempotencyKey, ?string $reason = null,
    ): void {
        DB::transaction(function () use ($actor, $ruleId, $expectedRevision, $nextStatus, $idempotencyKey, $reason): void {
            [$tenant, $workspace] = $this->context($actor, true);
            $this->idempotencyKey($idempotencyKey);
            if (! in_array($nextStatus, ['paused', 'active', 'cancelled'], true)) {
                throw ValidationException::withMessages(['status' => 'وضعیت انتخاب‌شده معتبر نیست.']);
            }
            $rule = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)->lockForUpdate()->first();
            abort_unless($rule, 404);
            $reason = trim((string) $reason);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'rule_id' => $ruleId,
                'expected_revision' => $expectedRevision, 'next_status' => $nextStatus, 'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('personal_finance_recurring_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر دیگری استفاده شده است.']);
                }

                return;
            }

            $allowed = match ($rule->status) {
                'active' => ['paused', 'cancelled'],
                'paused' => ['active', 'cancelled'],
                default => [],
            };
            if ((int) $rule->revision !== $expectedRevision) {
                abort(409, 'قاعده تکرارشونده توسط کاربر دیگری تغییر کرده است.');
            }
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'تغییر وضعیت از حالت فعلی مجاز نیست.']);
            }
            if ($nextStatus === 'cancelled' && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'برای لغو قاعده، دلیل لازم است.']);
            }

            DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->update(['status' => $nextStatus, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            $this->recordEvent($tenant->getKey(), $workspace->getKey(), $ruleId, $actor,
                'status_changed', $rule->status, $nextStatus, $rule->next_due_date, $idempotencyKey, $hash, $reason ?: null);
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.status_changed', $ruleId, [
                'from' => $rule->status, 'to' => $nextStatus,
            ]);
        });
    }

    public function reviewOccurrence(
        User $actor, int $ruleId, string $dueDate, string $action, string $idempotencyKey, ?string $note = null,
    ): int {
        return DB::transaction(function () use ($actor, $ruleId, $dueDate, $action, $idempotencyKey, $note): int {
            [$tenant, $workspace] = $this->context($actor, true);
            $this->idempotencyKey($idempotencyKey);
            if (! in_array($action, ['reviewed', 'skipped'], true)) {
                throw ValidationException::withMessages(['action' => 'عملیات بازبینی معتبر نیست.']);
            }
            $rule = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)->lockForUpdate()->first();
            abort_unless($rule, 404);

            $note = trim((string) $note);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'rule_id' => $ruleId,
                'due_date' => $dueDate, 'action' => $action, 'note' => $note,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('personal_finance_recurring_occurrences')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)
                    || (int) $existing->rule_id !== $ruleId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای موعد دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($rule->status !== 'active') {
                throw ValidationException::withMessages(['rule' => 'فقط قاعده فعال قابل بازبینی است.']);
            }
            if ($dueDate !== $rule->next_due_date || ($rule->end_date !== null && $dueDate > $rule->end_date)) {
                throw ValidationException::withMessages(['due_date' => 'این موعد، موعد بعدی فعال قاعده نیست.']);
            }

            $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'rule_id' => $ruleId, 'due_date' => $dueDate, 'status' => $action,
                'revision' => 1, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $hash,
                'reviewed_by' => $actor->getKey(), 'reviewed_at' => now(),
                'note' => $note ?: null, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $next = $this->nextDate($dueDate, $rule->cadence, $rule->timezone, $rule->start_date);
            $nextStatus = $rule->status;
            if ($rule->end_date !== null && $next > $rule->end_date) {
                $nextStatus = 'completed';
            }
            DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->update([
                    'next_due_date' => $next,
                    'status' => $nextStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordEvent($tenant->getKey(), $workspace->getKey(), $ruleId, $actor,
                'occurrence_'.$action, $rule->status, $nextStatus, $dueDate, $idempotencyKey, $hash, $note ?: null);
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.occurrence_'.$action, $ruleId, [
                'occurrence_id' => $occurrenceId, 'due_date' => $dueDate,
            ]);

            return $occurrenceId;
        });
    }
}
