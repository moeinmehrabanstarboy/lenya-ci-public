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
        private readonly RecordFinancialTransaction $transactions,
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

    private function resolveLocalDueAt(string $date, string $time, string $timezone): ?CarbonImmutable
    {
        $normalizedTime = substr($time, 0, 8);
        if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/', $normalizedTime) !== 1) {
            return null;
        }

        if (strlen($normalizedTime) === 5) {
            $normalizedTime .= ':00';
        }

        $localValue = $date.' '.$normalizedTime;

        try {
            $zone = new DateTimeZone($timezone);
            $wallClock = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $localValue, 'UTC');
            if (! $wallClock) {
                return null;
            }

            // Zero candidates means a DST gap; two candidates means a repeated
            // fall-back hour. Both are ambiguous for an exact scheduled posting.
            $transitions = $zone->getTransitions(
                $wallClock->getTimestamp() - 86400,
                $wallClock->getTimestamp() + 86400,
            );
            if (! is_array($transitions)) {
                return null;
            }

            $offsets = array_unique(array_map(
                static fn (array $transition): int => (int) $transition['offset'],
                $transitions,
            ));
            $candidates = [];

            foreach ($offsets as $offset) {
                $timestamp = $wallClock->getTimestamp() - $offset;
                $candidate = CarbonImmutable::createFromTimestamp($timestamp, 'UTC')->setTimezone($zone);

                if ($candidate->format('Y-m-d H:i:s') === $localValue) {
                    $candidates[$timestamp] = $candidate;
                }
            }

            if (count($candidates) !== 1) {
                return null;
            }

            return array_values($candidates)[0];
        } catch (\Throwable) {
            return null;
        }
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
            'dueTime' => substr((string) ($rule->due_time ?? '00:00:00'), 0, 5),
            'nextDuePreview' => $preview,
            'endDate' => $rule->end_date,
            'timezone' => $rule->timezone,
            'financialAccountId' => $rule->financial_account_id === null ? null : (int) $rule->financial_account_id,
            'destinationAccountId' => $rule->destination_account_id === null ? null : (int) $rule->destination_account_id,
            'categoryId' => $rule->category_id === null ? null : (int) $rule->category_id,
            'description' => $rule->description,
            'status' => $rule->status,
            'automaticPostingEnabled' => (bool) ($rule->automatic_posting_enabled ?? false),
            'revision' => (int) $rule->revision,
            'createdAt' => $rule->created_at,
        ];
    }

    public function pageData(User $actor): array
    {
        [$tenant, $workspace] = $this->context($actor);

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
                'occurrences.id', 'occurrences.rule_id', 'occurrences.due_date', 'occurrences.due_time',
                'occurrences.status', 'occurrences.revision', 'occurrences.reviewed_at',
                'occurrences.note', 'occurrences.ledger_entry_id', 'occurrences.posting_status',
                'occurrences.posting_attempts', 'occurrences.last_posting_error', 'occurrences.posted_at',
                'rules.title', 'rules.type', 'rules.amount', 'rules.currency',
            ])
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'ruleId' => (int) $item->rule_id,
                'title' => $item->title,
                'type' => $item->type,
                'amount' => (string) $item->amount,
                'currency' => $item->currency,
                'dueDate' => $item->due_date,
                'dueTime' => substr((string) ($item->due_time ?? '00:00:00'), 0, 5),
                'status' => $item->status,
                'revision' => (int) $item->revision,
                'reviewedAt' => $item->reviewed_at,
                'note' => $item->note,
                'ledgerEntryId' => $item->ledger_entry_id === null ? null : (int) $item->ledger_entry_id,
                'postingStatus' => $item->posting_status,
                'postingAttempts' => (int) $item->posting_attempts,
                'lastPostingError' => $item->last_posting_error,
                'postedAt' => $item->posted_at,
            ])->values();

        $notifications = DB::table('personal_finance_recurring_notifications as notifications')
            ->join('personal_finance_recurring_rules as rules', function ($join): void {
                $join->on('rules.id', '=', 'notifications.rule_id')
                    ->on('rules.tenant_id', '=', 'notifications.tenant_id')
                    ->on('rules.workspace_id', '=', 'notifications.workspace_id');
            })
            ->where('notifications.tenant_id', $tenant->getKey())
            ->where('notifications.workspace_id', $workspace->getKey())
            ->where('notifications.recipient_user_id', $actor->getKey())
            ->orderByDesc('notifications.occurred_at')
            ->orderByDesc('notifications.id')
            ->limit(30)
            ->get([
                'notifications.id',
                'notifications.event_key',
                'notifications.title',
                'notifications.message',
                'notifications.occurred_at',
                'notifications.read_at',
                'notifications.occurrence_id',
                'rules.timezone',
            ])
            ->map(fn (object $notification): array => [
                'id' => (int) $notification->id,
                'eventKey' => (string) $notification->event_key,
                'title' => (string) $notification->title,
                'message' => (string) $notification->message,
                'occurredAt' => CarbonImmutable::parse($notification->occurred_at, 'UTC')
                    ->setTimezone((string) $notification->timezone)
                    ->toIso8601String(),
                'timezone' => (string) $notification->timezone,
                'readAt' => $notification->read_at === null
                    ? null
                    : CarbonImmutable::parse($notification->read_at, 'UTC')
                        ->setTimezone((string) $notification->timezone)
                        ->toIso8601String(),
                'occurrenceId' => (int) $notification->occurrence_id,
            ])->values();

        $unreadNotificationCount = DB::table('personal_finance_recurring_notifications')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('recipient_user_id', $actor->getKey())
            ->whereNull('read_at')
            ->count();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'type' => $workspace->type],
            'timezoneDefault' => config('app.timezone'),
            'notifications' => $notifications,
            'unreadNotificationCount' => $unreadNotificationCount,
            'rules' => $rules->map(fn (object $rule): array => $this->rulePayload($rule))->values(),
            'occurrences' => $occurrences,
            'financialAccounts' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'type']),
            'categories' => FinancialCategory::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type']),
            'cadences' => self::CADENCES,
            'types' => self::TYPES,
            'automaticPostingEnabled' => false,
            'automaticPostingFeatureEnabled' => (bool) config('personal-finance.automatic_posting_enabled', false),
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
            $dueTime = trim((string) $data['due_time']);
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
                || ! preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $dueTime)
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
                'end_date' => $endDate, 'timezone' => $timezone, 'due_time' => $dueTime.':00',
                'financial_account_id' => $sourceId,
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
                'end_date' => $endDate, 'timezone' => $timezone, 'due_time' => $dueTime.':00',
                'financial_account_id' => $sourceId, 'destination_account_id' => $destinationId,
                'category_id' => $categoryId, 'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'status' => 'active', 'revision' => 1, 'idempotency_key' => $key,
                'payload_hash' => $payloadHash, 'created_by' => $actor->getKey(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->recordEvent($tenant->getKey(), $workspace->getKey(), $id, $actor,
                'created', null, 'active', null, $key, $payloadHash, null, $dueTime.':00');
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.created', $id, [
                'type' => $type, 'cadence' => $cadence, 'next_due_date' => $startDate,
                'due_time' => $dueTime.':00',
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
            $dueTime = trim((string) $data['due_time']);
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
                || ! preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $dueTime)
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
                'due_time' => $dueTime.':00',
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
                    'due_time' => $dueTime.':00',
                    'financial_account_id' => $sourceId,
                    'destination_account_id' => $destinationId,
                    'category_id' => $categoryId,
                    'description' => $description !== '' ? $description : null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $previousDueTime = substr((string) ($rule->due_time ?? '00:00:00'), 0, 5);
            if ($previousDueTime !== $dueTime) {
                DB::table('personal_finance_recurring_occurrences')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('rule_id', $ruleId)
                    ->where('due_date', $nextDueDate)
                    ->where('posting_status', 'needs_review')
                    ->update([
                        'due_time' => $dueTime.':00',
                        'posting_status' => 'retry_scheduled',
                        'posting_attempts' => 0,
                        'next_posting_attempt_at' => now(),
                        'last_posting_error' => null,
                        'updated_at' => now(),
                    ]);
            }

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
                $dueTime.':00',
            );

            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.updated', $ruleId, [
                'revision' => $expectedRevision + 1,
                'cadence' => $cadence,
                'next_due_date' => $nextDueDate,
                'due_time' => $dueTime.':00',
            ]);
        });
    }

    private function recordEvent(
        int $tenantId, int $workspaceId, int $ruleId, User $actor, string $eventKey,
        ?string $fromStatus, ?string $toStatus, ?string $dueDate, string $idempotencyKey, string $hash,
        ?string $reason = null,
        ?string $dueTime = null,
    ): void {
        DB::table('personal_finance_recurring_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'rule_id' => $ruleId,
            'actor_user_id' => $actor->getKey(), 'event_key' => $eventKey,
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'due_date' => $dueDate,
            'due_time' => $dueTime,
            'reason' => $reason, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $hash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function recordNotification(
        int $tenantId,
        int $workspaceId,
        int $recipientUserId,
        int $ruleId,
        int $occurrenceId,
        string $eventKey,
        string $title,
        string $message,
        string $idempotencyKey,
    ): void {
        DB::table('personal_finance_recurring_notifications')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'recipient_user_id' => $recipientUserId,
            'rule_id' => $ruleId,
            'occurrence_id' => $occurrenceId,
            'event_key' => $eventKey,
            'title' => mb_substr($title, 0, 180),
            'message' => mb_substr($message, 0, 500),
            'idempotency_key' => $idempotencyKey,
            'occurred_at' => now(),
            'read_at' => null,
            'created_at' => now(),
        ]);
    }

    public function markNotificationRead(User $actor, int $notificationId): void
    {
        [$tenant, $workspace] = $this->context($actor, true);

        DB::transaction(function () use ($actor, $tenant, $workspace, $notificationId): void {
            $notification = DB::table('personal_finance_recurring_notifications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('recipient_user_id', $actor->getKey())
                ->where('id', $notificationId)
                ->lockForUpdate()
                ->first();

            abort_unless($notification, 404);

            if ($notification->read_at === null) {
                DB::table('personal_finance_recurring_notifications')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('recipient_user_id', $actor->getKey())
                    ->where('id', $notificationId)
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
            }
        });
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
                'status_changed', $rule->status, $nextStatus, $rule->next_due_date, $idempotencyKey, $hash,
                $reason ?: null, (string) ($rule->due_time ?? '00:00:00'));
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.status_changed', $ruleId, [
                'from' => $rule->status, 'to' => $nextStatus,
            ]);
        });
    }

    public function setAutomaticPosting(
        User $actor,
        int $ruleId,
        bool $enabled,
        string $idempotencyKey,
    ): void {
        if ($enabled && ! (bool) config('personal-finance.automatic_posting_enabled', false)) {
            throw ValidationException::withMessages([
                'automatic_posting' => 'ثبت خودکار در این محیط فعال نیست؛ حالت یادآوری دستی حفظ شده است.',
            ]);
        }

        DB::transaction(function () use ($actor, $ruleId, $enabled, $idempotencyKey): void {
            [$tenant, $workspace] = $this->context($actor, true);
            $this->idempotencyKey($idempotencyKey);

            $rule = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->lockForUpdate()
                ->first();

            abort_unless($rule, 404);
            if (! in_array($rule->status, ['active', 'paused'], true)) {
                throw ValidationException::withMessages([
                    'automatic_posting' => 'فقط قاعده فعال یا متوقف‌شده قابل تغییر است.',
                ]);
            }
            if ($enabled && $rule->status !== 'active') {
                throw ValidationException::withMessages([
                    'automatic_posting' => 'برای فعال‌کردن ثبت خودکار، ابتدا قاعده را فعال کنید.',
                ]);
            }

            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'rule_id' => $ruleId,
                'enabled' => $enabled,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('personal_finance_recurring_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای تغییر دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $timestamp = now();
            DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->update([
                    'automatic_posting_enabled' => $enabled,
                    'automatic_posting_consented_at' => $enabled ? $timestamp : null,
                    'automatic_posting_consented_by' => $enabled ? $actor->getKey() : null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $timestamp,
                ]);

            $eventKey = $enabled ? 'automatic_posting_enabled' : 'automatic_posting_disabled';
            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $ruleId,
                $actor,
                $eventKey,
                (string) $rule->status,
                (string) $rule->status,
                (string) $rule->next_due_date,
                $idempotencyKey,
                $hash,
                $enabled
                    ? 'کاربر با اطلاع از ثبت سند دفترکل، ثبت خودکار را برای این قاعده فعال کرد.'
                    : 'کاربر ثبت خودکار را غیرفعال کرد.',
                (string) ($rule->due_time ?? '00:00:00'),
            );
            $this->audit(
                $tenant,
                $workspace,
                $actor,
                'personal_finance.recurring.'.$eventKey,
                $ruleId,
                ['enabled' => $enabled, 'revision' => (int) $rule->revision + 1],
            );
        }, 3);
    }

    /**
     * Process at most the current due occurrence for one explicitly consented rule.
     * The ledger write, occurrence snapshot and next-date advancement share one
     * database transaction; replay uses the same deterministic ledger idempotency key.
     *
     * @return array{status:string,ledgerEntryId?:int,occurrenceId?:int}
     */
    public function processDueAutomaticOccurrence(User $actor, int $ruleId): array
    {
        if (! (bool) config('personal-finance.automatic_posting_enabled', false)) {
            return ['status' => 'feature_disabled'];
        }

        [$tenant, $workspace] = $this->context($actor, true);

        return DB::transaction(function () use ($actor, $tenant, $workspace, $ruleId): array {
            $rule = DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->lockForUpdate()
                ->first();

            abort_unless($rule, 404);
            if (! (bool) $rule->automatic_posting_enabled || $rule->status !== 'active') {
                return ['status' => 'not_enabled'];
            }

            $dueDate = (string) $rule->next_due_date;
            $localToday = CarbonImmutable::now((string) $rule->timezone)->toDateString();
            if ($dueDate > $localToday) {
                return ['status' => 'not_due'];
            }

            if ($rule->end_date !== null && $dueDate > (string) $rule->end_date) {
                DB::table('personal_finance_recurring_rules')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $ruleId)
                    ->update([
                        'status' => 'completed',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);

                return ['status' => 'completed'];
            }

            $occurrence = DB::table('personal_finance_recurring_occurrences')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('rule_id', $ruleId)
                ->where('due_date', $dueDate)
                ->lockForUpdate()
                ->first();

            if ($occurrence && $occurrence->posting_status === 'posted') {
                return [
                    'status' => 'already_posted',
                    'occurrenceId' => (int) $occurrence->id,
                    'ledgerEntryId' => (int) $occurrence->ledger_entry_id,
                ];
            }
            if ($occurrence && $occurrence->posting_status === 'needs_review') {
                return ['status' => 'needs_review', 'occurrenceId' => (int) $occurrence->id];
            }
            if ($occurrence && $occurrence->next_posting_attempt_at !== null
                && now()->lt($occurrence->next_posting_attempt_at)) {
                return ['status' => 'retry_scheduled', 'occurrenceId' => (int) $occurrence->id];
            }

            $dueTime = substr((string) ($occurrence?->due_time ?? $rule->due_time ?? '00:00:00'), 0, 8);
            $postingKey = 'pfr-'.substr(hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $ruleId,
                $dueDate,
            ])), 0, 60);
            $dueAt = $this->resolveLocalDueAt($dueDate, $dueTime, (string) $rule->timezone);

            if (! $dueAt) {
                $error = 'ساعت محلی انتخاب‌شده در این تاریخ ناموجود یا مبهم است (تغییر ساعت تابستانی). زمان قاعده را اصلاح کنید یا موعد را رد کنید.';
                $hash = hash('sha256', json_encode([
                    'rule_id' => $ruleId,
                    'due_date' => $dueDate,
                    'due_time' => $dueTime,
                    'posting_key' => $postingKey,
                    'status' => 'needs_review',
                    'reason' => 'nonexistent_local_time',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                $timestamp = now();

                $values = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'rule_id' => $ruleId,
                    'due_date' => $dueDate,
                    'due_time' => $dueTime,
                    'status' => 'pending',
                    'revision' => 1,
                    'idempotency_key' => $postingKey,
                    'payload_hash' => $hash,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'note' => null,
                    'ledger_entry_id' => null,
                    'posting_status' => 'needs_review',
                    'posting_attempts' => 0,
                    'posting_idempotency_key' => $postingKey,
                    'next_posting_attempt_at' => null,
                    'last_posting_error' => $error,
                    'posted_at' => null,
                    'created_at' => $occurrence?->created_at ?? $timestamp,
                    'updated_at' => $timestamp,
                ];

                if ($occurrence) {
                    unset(
                        $values['tenant_id'],
                        $values['workspace_id'],
                        $values['rule_id'],
                        $values['due_date'],
                        $values['due_time'],
                        $values['created_at'],
                    );
                    DB::table('personal_finance_recurring_occurrences')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $occurrence->id)
                        ->update($values);
                    $occurrenceId = (int) $occurrence->id;
                } else {
                    $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')->insertGetId($values);
                }

                $eventKey = 'pfr-e-'.substr(hash('sha256', $postingKey.'|nonexistent-local-time'), 0, 58);
                $this->recordEvent(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $ruleId,
                    $actor,
                    'automatic_posting_blocked_invalid_local_time',
                    (string) $rule->status,
                    (string) $rule->status,
                    $dueDate,
                    $eventKey,
                    $hash,
                    'ساعت محلی در این تاریخ ناموجود یا مبهم است؛ هیچ سند مالی ثبت نشد.',
                    $dueTime,
                );
                $this->audit(
                    $tenant,
                    $workspace,
                    $actor,
                    'personal_finance.recurring.automatic_posting_blocked_invalid_local_time',
                    $ruleId,
                    ['occurrence_id' => $occurrenceId, 'due_date' => $dueDate, 'due_time' => $dueTime],
                );

                $this->recordNotification(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    $ruleId,
                    $occurrenceId,
                    'automatic_posting_needs_review',
                    'موعد تکرارشونده نیازمند بررسی است',
                    'زمان محلی انتخاب‌شده ناموجود یا مبهم است؛ هیچ سند مالی ثبت نشد.',
                    'pfr-n-'.substr(hash('sha256', $postingKey.'|invalid-local-time'), 0, 58),
                );

                return ['status' => 'needs_review', 'occurrenceId' => $occurrenceId];
            }

            if ($dueAt->greaterThan(CarbonImmutable::now((string) $rule->timezone))) {
                return ['status' => 'not_due'];
            }

            $attempt = (int) ($occurrence->posting_attempts ?? 0) + 1;
            $amountDescription = mb_substr(
                'تراکنش تکرارشونده: '.trim((string) ($rule->description ?: $rule->title)),
                0,
                255,
            );

            try {
                $entry = $this->transactions->execute($workspace, $actor, [
                    'type' => (string) $rule->type,
                    'amount' => (string) $rule->amount,
                    'currency' => (string) $rule->currency,
                    'financial_account_id' => $rule->financial_account_id === null
                        ? null
                        : (int) $rule->financial_account_id,
                    'destination_account_id' => $rule->destination_account_id === null
                        ? null
                        : (int) $rule->destination_account_id,
                    'category_id' => $rule->category_id === null ? null : (int) $rule->category_id,
                    'description' => $amountDescription,
                    'occurred_at' => $dueAt,
                    'idempotency_key' => $postingKey,
                ]);
            } catch (\Throwable $exception) {
                $needsReview = $attempt >= 5;
                $retryAt = $needsReview
                    ? null
                    : now()->addSeconds(min(3600, 60 * (2 ** min(6, $attempt - 1))));
                $error = 'ثبت خودکار انجام نشد؛ برای جلوگیری از ثبت ناقص، موعد در صف تلاش مجدد یا بررسی دستی باقی ماند.';
                $hash = hash('sha256', json_encode([
                    'rule_id' => $ruleId,
                    'due_date' => $dueDate,
                    'due_time' => $dueTime,
                    'posting_key' => $postingKey,
                    'attempt' => $attempt,
                    'status' => $needsReview ? 'needs_review' : 'retry_scheduled',
                ], JSON_THROW_ON_ERROR));

                $values = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'rule_id' => $ruleId,
                    'due_date' => $dueDate,
                    'due_time' => $dueTime,
                    'status' => 'pending',
                    'revision' => 1,
                    'idempotency_key' => $postingKey,
                    'payload_hash' => $hash,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'note' => null,
                    'ledger_entry_id' => null,
                    'posting_status' => $needsReview ? 'needs_review' : 'retry_scheduled',
                    'posting_attempts' => $attempt,
                    'posting_idempotency_key' => $postingKey,
                    'next_posting_attempt_at' => $retryAt,
                    'last_posting_error' => $error,
                    'posted_at' => null,
                    'created_at' => $occurrence?->created_at ?? now(),
                    'updated_at' => now(),
                ];

                if ($occurrence) {
                    unset($values['tenant_id'], $values['workspace_id'], $values['rule_id'], $values['due_date'], $values['due_time'], $values['created_at']);
                    DB::table('personal_finance_recurring_occurrences')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $occurrence->id)
                        ->update($values);
                    $occurrenceId = (int) $occurrence->id;
                } else {
                    $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')->insertGetId($values);
                }

                $eventIdempotencyKey = 'pfr-e-'.substr(hash('sha256', $postingKey.'|'.$attempt), 0, 58);
                $this->recordEvent(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $ruleId,
                    $actor,
                    'automatic_posting_failed',
                    (string) $rule->status,
                    (string) $rule->status,
                    $dueDate,
                    $eventIdempotencyKey,
                    $hash,
                    $needsReview ? 'حداکثر تلاش خودکار انجام شد؛ بررسی دستی لازم است.' : 'تلاش مجدد با تأخیر افزایشی زمان‌بندی شد.',
                    $dueTime,
                );
                $this->audit(
                    $tenant,
                    $workspace,
                    $actor,
                    'personal_finance.recurring.automatic_posting_failed',
                    $ruleId,
                    ['occurrence_id' => $occurrenceId, 'attempt' => $attempt, 'needs_review' => $needsReview],
                );

                \Illuminate\Support\Facades\Log::warning('Personal recurring ledger posting failed.', [
                    'tenant_id' => (int) $tenant->getKey(),
                    'workspace_id' => (int) $workspace->getKey(),
                    'rule_id' => $ruleId,
                    'attempt' => $attempt,
                    'exception' => get_class($exception),
                ]);

                $this->recordNotification(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    $ruleId,
                    $occurrenceId,
                    $needsReview ? 'automatic_posting_needs_review' : 'automatic_posting_retry_scheduled',
                    $needsReview
                        ? 'موعد تکرارشونده نیازمند بررسی است'
                        : 'تلاش مجدد برای ثبت تراکنش زمان‌بندی شد',
                    $needsReview
                        ? 'حداکثر تلاش خودکار انجام شد؛ ثبت مالی متوقف ماند و بررسی دستی لازم است.'
                        : 'ثبت خودکار انجام نشد؛ تلاش مجدد با تأخیر زمان‌بندی شد.',
                    'pfr-n-'.substr(hash('sha256', $postingKey.'|'.($needsReview ? 'needs-review' : 'retry-scheduled')), 0, 58),
                );

                return [
                    'status' => $needsReview ? 'needs_review' : 'retry_scheduled',
                    'occurrenceId' => $occurrenceId,
                ];
            }

            $timestamp = now();
            $hash = hash('sha256', json_encode([
                'rule_id' => $ruleId,
                'due_date' => $dueDate,
                'due_time' => $dueTime,
                'ledger_entry_id' => (int) $entry->getKey(),
                'posting_key' => $postingKey,
            ], JSON_THROW_ON_ERROR));

            $values = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'rule_id' => $ruleId,
                'due_date' => $dueDate,
                'due_time' => $dueTime,
                'status' => 'posted',
                'revision' => 1,
                'idempotency_key' => $postingKey,
                'payload_hash' => $hash,
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => $timestamp,
                'note' => 'سند دفترکل با رضایت قبلی کاربر ثبت شد؛ پرداخت بانکی انجام نشده است.',
                'ledger_entry_id' => $entry->getKey(),
                'posting_status' => 'posted',
                'posting_attempts' => $attempt,
                'posting_idempotency_key' => $postingKey,
                'next_posting_attempt_at' => null,
                'last_posting_error' => null,
                'posted_at' => $timestamp,
                'created_at' => $occurrence?->created_at ?? $timestamp,
                'updated_at' => $timestamp,
            ];

            if ($occurrence) {
                unset($values['tenant_id'], $values['workspace_id'], $values['rule_id'], $values['due_date'], $values['due_time'], $values['created_at']);
                DB::table('personal_finance_recurring_occurrences')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $occurrence->id)
                    ->update($values);
                $occurrenceId = (int) $occurrence->id;
            } else {
                $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')->insertGetId($values);
            }

            $nextDate = $this->nextDate($dueDate, $rule->cadence, $rule->timezone, $rule->start_date);
            $nextStatus = $rule->end_date !== null && $nextDate > (string) $rule->end_date
                ? 'completed'
                : 'active';

            DB::table('personal_finance_recurring_rules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleId)
                ->update([
                    'next_due_date' => $nextDate,
                    'status' => $nextStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $timestamp,
                ]);

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $ruleId,
                $actor,
                'automatic_posting_succeeded',
                (string) $rule->status,
                $nextStatus,
                $dueDate,
                'pfr-e-'.substr(hash('sha256', $postingKey.'|posted'), 0, 58),
                $hash,
                'سند دفترکل ثبت شد؛ وجهی به حساب بانکی پرداخت یا دریافت نشده است.',
                $dueTime,
            );
            $this->audit(
                $tenant,
                $workspace,
                $actor,
                'personal_finance.recurring.automatic_posting_succeeded',
                $ruleId,
                ['occurrence_id' => $occurrenceId, 'ledger_entry_id' => (int) $entry->getKey()],
            );

            $this->recordNotification(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $ruleId,
                $occurrenceId,
                'automatic_posting_succeeded',
                'تراکنش تکرارشونده در دفترکل ثبت شد',
                'سند دفترکل برای موعد تعیین‌شده ثبت شد؛ هیچ پرداخت یا دریافت بانکی انجام نشده است.',
                'pfr-n-'.substr(hash('sha256', $postingKey.'|posted'), 0, 58),
            );

            return [
                'status' => 'posted',
                'occurrenceId' => $occurrenceId,
                'ledgerEntryId' => (int) $entry->getKey(),
            ];
        }, 3);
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
                'due_date' => $dueDate, 'due_time' => (string) ($rule->due_time ?? '00:00:00'),
                'action' => $action, 'note' => $note,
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
            $dueTime = (string) ($rule->due_time ?? '00:00:00');
            $dueAt = $this->resolveLocalDueAt($dueDate, $dueTime, (string) $rule->timezone);
            if (! $dueAt && $action !== 'skipped') {
                throw ValidationException::withMessages([
                    'due_date' => 'این ساعت محلی در تاریخ انتخاب‌شده ناموجود یا مبهم است؛ زمان قاعده را اصلاح یا موعد را رد کنید.',
                ]);
            }
            if ($dueAt && $dueAt->greaterThan(CarbonImmutable::now((string) $rule->timezone))) {
                throw ValidationException::withMessages(['due_date' => 'هنوز به ساعت تعیین‌شده برای این موعد نرسیده است.']);
            }

            $occurrence = DB::table('personal_finance_recurring_occurrences')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('rule_id', $ruleId)
                ->where('due_date', $dueDate)
                ->lockForUpdate()
                ->first();

            if ($occurrence && $occurrence->posting_status === 'posted') {
                throw ValidationException::withMessages([
                    'due_date' => 'این موعد قبلاً در دفترکل ثبت شده و از مسیر بازبینی دستی قابل تغییر نیست.',
                ]);
            }
            if ($occurrence && in_array($occurrence->status, ['reviewed', 'skipped'], true)) {
                throw ValidationException::withMessages([
                    'due_date' => 'این موعد قبلاً تعیین تکلیف شده است.',
                ]);
            }

            $timestamp = now();
            if ($occurrence) {
                DB::table('personal_finance_recurring_occurrences')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $occurrence->id)
                    ->update([
                        'due_time' => $dueTime,
                        'status' => $action,
                        'revision' => DB::raw('revision + 1'),
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $hash,
                        'reviewed_by' => $actor->getKey(),
                        'reviewed_at' => $timestamp,
                        'note' => $note ?: null,
                        'posting_status' => 'not_applicable',
                        'next_posting_attempt_at' => null,
                        'updated_at' => $timestamp,
                    ]);
                $occurrenceId = (int) $occurrence->id;
            } else {
                $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'rule_id' => $ruleId, 'due_date' => $dueDate, 'due_time' => $dueTime,
                    'status' => $action,
                    'revision' => 1, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $hash,
                    'reviewed_by' => $actor->getKey(), 'reviewed_at' => $timestamp,
                    'note' => $note ?: null, 'posting_status' => 'not_applicable',
                    'posting_attempts' => 0, 'posting_idempotency_key' => null,
                    'next_posting_attempt_at' => null, 'last_posting_error' => null,
                    'posted_at' => null, 'ledger_entry_id' => null,
                    'created_at' => $timestamp, 'updated_at' => $timestamp,
                ]);
            }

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
                'occurrence_'.$action, $rule->status, $nextStatus, $dueDate, $idempotencyKey, $hash,
                $note ?: null, $dueTime);
            $this->audit($tenant, $workspace, $actor, 'personal_finance.recurring.occurrence_'.$action, $ruleId, [
                'occurrence_id' => $occurrenceId, 'due_date' => $dueDate, 'due_time' => $dueTime,
            ]);

            return $occurrenceId;
        });
    }
}
