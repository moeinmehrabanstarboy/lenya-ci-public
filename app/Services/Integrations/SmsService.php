<?php

namespace App\Services\Integrations;

use App\Jobs\ApplySmsDeliveryReportJob;
use App\Jobs\SendSmsJob;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SmsService
{
    public const EVENT_KEYS = [
        'sale.posted',
        'sale.returned',
        'purchase.received',
        'financial.receivable.payment_recorded',
        'financial.payable.payment_recorded',
        'financial.receivable.due_reminder',
        'financial.payable.due_reminder',
        'hospitality.reservation.confirmed',
        'hospitality.reservation.cancelled',
        'hospitality.reservation.updated',
        'hospitality.stay.checked_in',
        'hospitality.stay.checked_out',
        'hospitality.folio.payment_recorded',
        'loyalty.member.enrolled',
        'loyalty.member.reactivated',
        'loyalty.member.deactivated',
        'loyalty.points.earned',
        'loyalty.points.redeemed',
        'loyalty.return.adjusted',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly SmsProvider $provider,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
    ) {}

    private function context(int $workspaceId, ?User $actor, bool $write = true, bool $trustedOperation = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        if ($actor === null) {
            if (! $trustedOperation) {
                throw new AuthorizationException('برای عملیات کاربرمحور، Actor معتبر لازم است.');
            }

            return [$tenant, $workspace];
        }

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
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        if (! $trustedOperation) {
            $role = (string) $membership->role;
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
            );
        }

        return [$tenant, $workspace];
    }

    private function audit(int $tenantId, int $workspaceId, ?int $actorId, string $event, string $subject, int $id, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => $subject,
            'subject_id' => $id,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey());

        $consentParties = $scope(DB::table('operations_parties'))
            ->whereIn('type', ['customer', 'supplier', 'both'])
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'phone']);

        $consents = $scope(DB::table('sms_consents'))
            ->whereIn('party_id', $consentParties->pluck('id'))
            ->orderByDesc('id')
            ->get(['party_id', 'category', 'status', 'created_at']);

        $deliveryByCategory = $scope(DB::table('sms_messages'))
            ->select('category')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN status = 'unknown' THEN 1 ELSE 0 END) as unknown")
            ->selectRaw("SUM(CASE WHEN status IN ('queued', 'retrying', 'sending', 'sent') THEN 1 ELSE 0 END) as pending")
            ->groupBy('category')
            ->orderBy('category')
            ->get();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'settings' => $scope(DB::table('sms_workspace_settings'))->first(),
            'templates' => $scope(DB::table('sms_templates'))->orderBy('name')->get(),
            'messages' => $scope(DB::table('sms_messages'))
                ->leftJoin('operations_parties', function ($join): void {
                    $join->on('operations_parties.id', '=', 'sms_messages.party_id')
                        ->on('operations_parties.tenant_id', '=', 'sms_messages.tenant_id')
                        ->on('operations_parties.workspace_id', '=', 'sms_messages.workspace_id');
                })
                ->orderByDesc('sms_messages.id')
                ->limit(100)
                ->get([
                    'sms_messages.id',
                    'sms_messages.provider_message_id',
                    'sms_messages.category',
                    'sms_messages.event_key',
                    'sms_messages.status',
                    'sms_messages.attempts',
                    'sms_messages.provider_status_code',
                    'sms_messages.last_error',
                    'sms_messages.sent_at',
                    'sms_messages.delivered_at',
                    'sms_messages.created_at',
                    'operations_parties.name as party_name',
                ]),
            'consentParties' => $consentParties,
            'consents' => $consents,
            'summary' => [
                'queued' => $scope(DB::table('sms_messages'))->whereIn('status', ['queued', 'retrying'])->count(),
                'sent' => $scope(DB::table('sms_messages'))->whereIn('status', ['sent', 'delivered'])->count(),
                'failed' => $scope(DB::table('sms_messages'))->where('status', 'failed')->count(),
                'unknown' => $scope(DB::table('sms_messages'))->where('status', 'unknown')->count(),
            ],
            'analytics' => [
                'deliveryByCategory' => $deliveryByCategory,
            ],
            'environmentProviderConfigured' => config('services.sms.enabled')
                && filled(config('services.sms.api_url'))
                && filled(config('services.sms.api_key')),
        ];
    }

    /**
     * Return a privacy-minimized delivery summary for the current Workspace.
     *
     * @return array{workspace_name: string, period_days: int, total_messages: int, by_status: list<array{status: string, count: int}>}
     */
    public function assistantDeliveryStatusSummary(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $from = now()->subDays(30);

        $rows = DB::table('sms_messages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('created_at', '>=', $from)
            ->select('status')
            ->selectRaw('COUNT(*) AS message_count')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $knownStatuses = ['queued', 'sending', 'retrying', 'sent', 'delivered', 'failed'];
        $byStatus = [];
        foreach ($knownStatuses as $status) {
            $byStatus[] = [
                'status' => $status,
                'count' => (int) ($rows->get($status)?->message_count ?? 0),
            ];
        }

        $otherCount = $rows
            ->reject(static fn (object $row, string $status): bool => in_array($status, $knownStatuses, true))
            ->sum(static fn (object $row): int => (int) $row->message_count);
        // Always include the schema's aggregate bucket so an empty
        // Workspace still returns at least one valid status item.
        $byStatus[] = ['status' => 'other', 'count' => $otherCount];

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'period_days' => 30,
            'total_messages' => array_sum(array_column($byStatus, 'count')),
            'by_status' => $byStatus,
        ];
    }

    public function updateSettings(int $workspaceId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $values = [
                'sender_id' => filled($data['sender_id'] ?? null) ? trim($data['sender_id']) : null,
                'enabled' => (bool) ($data['enabled'] ?? false),
                'transactional_enabled' => (bool) ($data['transactional_enabled'] ?? true),
                'marketing_enabled' => (bool) ($data['marketing_enabled'] ?? false),
                'daily_message_limit' => (int) ($data['daily_message_limit'] ?? 100),
                'updated_at' => now(),
            ];

            $existingSettings = DB::table('sms_workspace_settings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingSettings) {
                DB::table('sms_workspace_settings')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->update($values);
                $settingsId = (int) $existingSettings->id;
            } else {
                $settingsId = (int) DB::table('sms_workspace_settings')->insertGetId([
                    ...$values,
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'created_at' => now(),
                ]);
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'sms.settings.updated', 'sms_workspace_settings', $settingsId);
        });
    }

    public function storeTemplate(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $id = DB::table('sms_templates')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'category' => $data['category'],
                'event_key' => filled($data['event_key'] ?? null) ? trim($data['event_key']) : null,
                'body' => trim($data['body']),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'sms.template.created', 'sms_template', $id);

            return $id;
        });
    }

    public function updateTemplate(int $workspaceId, int $templateId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $templateId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $template = DB::table('sms_templates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $templateId)
                ->lockForUpdate()
                ->first();

            abort_unless($template, 404);

            $eventKey = filled($data['event_key'] ?? null)
                ? trim((string) $data['event_key'])
                : null;

            DB::table('sms_templates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $templateId)
                ->update([
                    'name' => trim((string) $data['name']),
                    'category' => (string) $data['category'],
                    'event_key' => $eventKey,
                    'body' => trim((string) $data['body']),
                    'is_active' => (bool) $data['is_active'],
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'sms.template.updated',
                'sms_template',
                $templateId,
                [
                    'previous_event_key' => $template->event_key,
                    'event_key' => $eventKey,
                    'category' => (string) $data['category'],
                    'is_active' => (bool) $data['is_active'],
                ],
            );
        });
    }

    public function setTemplateStatus(int $workspaceId, int $templateId, User $actor, bool $active): void
    {
        DB::transaction(function () use ($workspaceId, $templateId, $actor, $active): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $template = DB::table('sms_templates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $templateId)
                ->lockForUpdate()
                ->first();

            abort_unless($template, 404);

            if ((bool) $template->is_active === $active) {
                return;
            }

            DB::table('sms_templates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $templateId)
                ->update(['is_active' => $active, 'updated_at' => now()]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                $active ? 'sms.template.activated' : 'sms.template.deactivated',
                'sms_template',
                $templateId,
                ['event_key' => $template->event_key, 'category' => $template->category],
            );
        });
    }

    public function recordConsent(int $workspaceId, int $partyId, User $actor, string $category, string $status, string $source = 'workspace_admin'): void
    {
        DB::transaction(function () use ($workspaceId, $partyId, $actor, $category, $status, $source): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $party = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->whereIn('type', ['customer', 'supplier', 'both'])
                ->lockForUpdate()
                ->first();

            abort_unless($party, 404);

            DB::table('sms_consents')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'category' => $category,
                'status' => $status,
                'source' => $source,
                'recorded_by' => $actor->getKey(),
                'granted_at' => $status === 'granted' ? now() : null,
                'revoked_at' => $status === 'revoked' ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'sms.consent.'.$status, 'operations_party', $partyId, [
                'category' => $category,
                'source' => $source,
            ]);
        });
    }

    private function currentConsent(object $tenant, Workspace $workspace, int $partyId, string $category): ?object
    {
        return DB::table('sms_consents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('party_id', $partyId)
            ->where('category', $category)
            ->orderByDesc('id')
            ->first();
    }

    public function queueMessage(
        int $workspaceId,
        int $partyId,
        ?User $actor,
        string $category,
        string $body,
        string $idempotencyKey,
        ?int $templateId = null,
        ?string $eventKey = null,
        bool $trustedOperation = false,
    ): int {
        if (! in_array($category, ['transactional', 'marketing'], true)) {
            throw ValidationException::withMessages(['category' => 'دسته پیامک معتبر نیست.']);
        }

        if ($body === '' || mb_strlen($body) > 4000) {
            throw ValidationException::withMessages(['body' => 'متن پیامک الزامی است و باید حداکثر ۴۰۰۰ نویسه باشد.']);
        }

        if (! preg_match('/^[A-Za-z0-9._:-]{16,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'کلید جلوگیری از ارسال تکراری معتبر نیست.']);
        }

        return DB::transaction(function () use ($workspaceId, $partyId, $actor, $category, $body, $idempotencyKey, $templateId, $eventKey, $trustedOperation): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, ! $trustedOperation, $trustedOperation);
            $settings = DB::table('sms_workspace_settings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if (! $settings || ! $settings->enabled || ! config('services.sms.enabled')) {
                throw ValidationException::withMessages(['sms' => 'ارسال پیامک برای این Workspace یا Environment فعال نیست.']);
            }

            if (($category === 'marketing' && ! $settings->marketing_enabled)
                || ($category === 'transactional' && ! $settings->transactional_enabled)) {
                throw ValidationException::withMessages(['sms' => 'ارسال این دسته پیامک در تنظیمات Workspace غیرفعال است.']);
            }

            $party = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->where('status', 'active')
                ->whereNotNull('phone')
                ->lockForUpdate()
                ->first(['id', 'phone']);

            if (! $party || trim((string) $party->phone) === '') {
                throw ValidationException::withMessages(['party_id' => 'طرف‌حساب معتبر با شماره تلفن ثبت‌شده انتخاب نشده است.']);
            }

            $consent = $this->currentConsent($tenant, $workspace, $partyId, $category);
            if (! $consent || $consent->status !== 'granted') {
                throw ValidationException::withMessages(['consent' => 'برای این دسته پیامک، رضایت معتبر و فعال مشتری ثبت نشده است.']);
            }

            $existing = DB::table('sms_messages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                $existingBody = Crypt::decryptString((string) $existing->body_encrypted);
                if ((int) $existing->party_id !== $partyId || $existingBody !== $body || $existing->category !== $category) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید قبلاً با متن یا گیرنده متفاوتی ثبت شده است.']);
                }

                return (int) $existing->id;
            }

            $organizationTimezone = (string) (DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('timezone') ?: config('app.timezone', 'UTC'));
            $workspaceDayStartUtc = Carbon::now($organizationTimezone)
                ->startOfDay()
                ->utc();

            $todayCount = DB::table('sms_messages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('created_at', '>=', $workspaceDayStartUtc->toDateTimeString())
                ->count();

            if ($todayCount >= (int) $settings->daily_message_limit) {
                throw ValidationException::withMessages(['sms' => 'محدودیت روزانه پیامک این Workspace به پایان رسیده است.']);
            }

            $id = (int) DB::table('sms_messages')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'template_id' => $templateId,
                'category' => $category,
                'event_key' => $eventKey,
                'recipient_phone_encrypted' => Crypt::encryptString((string) $party->phone),
                'body_encrypted' => Crypt::encryptString($body),
                'status' => 'queued',
                'idempotency_key' => $idempotencyKey,
                'attempts' => 0,
                'created_by' => $actor?->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor?->getKey(), 'sms.message.queued', 'sms_message', $id, [
                'party_id' => $partyId,
                'category' => $category,
                'event_key' => $eventKey,
            ]);

            SendSmsJob::dispatch($id)->afterCommit();

            return $id;
        });
    }

    public function queueEvent(
        int $workspaceId,
        int $partyId,
        ?User $actor,
        string $eventKey,
        int $sourceId,
        array $variables = [],
        bool $trustedOperation = false,
    ): ?int {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, ! $trustedOperation, $trustedOperation);
        $settings = DB::table('sms_workspace_settings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first();

        if (! $settings || ! $settings->enabled || ! $settings->transactional_enabled || ! config('services.sms.enabled')) {
            return null;
        }

        $consent = $this->currentConsent($tenant, $workspace, $partyId, 'transactional');
        if (! $consent || $consent->status !== 'granted') {
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor?->getKey(), 'sms.event.skipped', 'operations_party', $partyId, [
                'event_key' => $eventKey,
                'reason' => 'transactional_consent_missing',
            ]);

            return null;
        }

        $template = DB::table('sms_templates')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', $eventKey)
            ->where('category', 'transactional')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if (! $template) {
            return null;
        }

        $body = preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/', static function (array $match) use ($variables): string {
            $value = $variables[$match[1]] ?? '';

            return is_scalar($value) ? (string) $value : '';
        }, (string) $template->body) ?? '';

        try {
            return $this->queueMessage(
                $workspaceId,
                $partyId,
                $actor,
                'transactional',
                $body,
                'event:'.$eventKey.':'.$sourceId,
                (int) $template->id,
                $eventKey,
                $trustedOperation,
            );
        } catch (ValidationException) {
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor?->getKey(), 'sms.event.skipped', 'operations_party', $partyId, [
                'event_key' => $eventKey,
                'source_id' => $sourceId,
                'reason' => 'workspace_policy_or_rate_limit',
            ]);

            return null;
        }
    }

    public function sendBulk(int $workspaceId, User $actor, array $partyIds, string $body, string $category, string $batchKey): array
    {
        if (count($partyIds) < 1 || count($partyIds) > 100) {
            throw ValidationException::withMessages(['party_ids' => 'ارسال گروهی باید بین ۱ تا ۱۰۰ مخاطب داشته باشد.']);
        }

        if (! preg_match('/^[A-Za-z0-9._:-]{16,80}$/', $batchKey)) {
            throw ValidationException::withMessages(['batch_key' => 'شناسه دسته ارسال معتبر نیست.']);
        }

        $queued = [];
        $skipped = [];

        foreach (array_values(array_unique(array_map('intval', $partyIds))) as $partyId) {
            try {
                $queued[] = $this->queueMessage(
                    $workspaceId,
                    $partyId,
                    $actor,
                    $category,
                    $body,
                    $batchKey.':'.$partyId,
                );
            } catch (ValidationException) {
                $skipped[] = $partyId;
            }
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    public function deliver(int $messageId): void
    {
        $claim = DB::transaction(function () use ($messageId): ?array {
            $message = DB::table('sms_messages')
                ->where('id', $messageId)
                ->lockForUpdate()
                ->first();

            if (! $message || in_array($message->status, ['sent', 'delivered', 'failed'], true)) {
                return null;
            }

            if ($message->status === 'sending'
                && $message->sending_at !== null
                && now()->lessThan(Carbon::parse($message->sending_at)->addMinutes(10))) {
                return null;
            }

            $settings = DB::table('sms_workspace_settings')
                ->where('tenant_id', $message->tenant_id)
                ->where('workspace_id', $message->workspace_id)
                ->first();

            if (! $settings || ! $settings->enabled) {
                DB::table('sms_messages')->where('id', $messageId)->update([
                    'status' => 'failed',
                    'sending_at' => null,
                    'last_error' => 'ارسال پیامک در تنظیمات Workspace خاموش شده است.',
                    'updated_at' => now(),
                ]);

                return null;
            }

            $attempt = (int) $message->attempts + 1;
            if ($attempt > 4) {
                DB::table('sms_messages')
                    ->where('tenant_id', $message->tenant_id)
                    ->where('workspace_id', $message->workspace_id)
                    ->where('id', $messageId)
                    ->update([
                        'status' => 'failed',
                        'sending_at' => null,
                        'last_error' => 'حداکثر تعداد تلاش‌های ارسال پیامک به پایان رسیده است.',
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $message->tenant_id,
                    (int) $message->workspace_id,
                    $message->created_by === null ? null : (int) $message->created_by,
                    'sms.message.failed',
                    'sms_message',
                    $messageId,
                    ['attempts' => (int) $message->attempts],
                );

                return null;
            }

            DB::table('sms_messages')->where('id', $messageId)->update([
                'status' => 'sending',
                'sending_at' => now(),
                'attempts' => $attempt,
                'updated_at' => now(),
            ]);

            return [
                'message' => $message,
                'settings' => $settings,
                'attempt' => $attempt,
            ];
        });

        if ($claim === null) {
            return;
        }

        $message = $claim['message'];
        $settings = $claim['settings'];
        $attempt = $claim['attempt'];

        $providerDispatchStarted = false;
        try {
            $recipient = Crypt::decryptString((string) $message->recipient_phone_encrypted);
            $body = Crypt::decryptString((string) $message->body_encrypted);

            // Serialize final consent validation with consent changes. The provider
            // call runs while the party row is locked so a concurrent revocation
            // cannot commit between the final check and dispatch.
            $response = DB::transaction(function () use (
                $message,
                $messageId,
                $recipient,
                $body,
                &$providerDispatchStarted,
            ): ?array {
                $settings = DB::table('sms_workspace_settings')
                    ->where('tenant_id', $message->tenant_id)
                    ->where('workspace_id', $message->workspace_id)
                    ->lockForUpdate()
                    ->first();

                $party = $message->party_id === null
                    ? null
                    : DB::table('operations_parties')
                        ->where('tenant_id', $message->tenant_id)
                        ->where('workspace_id', $message->workspace_id)
                        ->where('id', $message->party_id)
                        ->lockForUpdate()
                        ->first(['id', 'status', 'phone']);

                $consent = $party
                    ? DB::table('sms_consents')
                        ->where('tenant_id', $message->tenant_id)
                        ->where('workspace_id', $message->workspace_id)
                        ->where('party_id', $party->id)
                        ->where('category', $message->category)
                        ->orderByDesc('id')
                        ->first()
                    : null;

                $suppressionReason = match (true) {
                    ! $settings || ! $settings->enabled => 'workspace_disabled',
                    $message->category === 'marketing' && ! $settings->marketing_enabled => 'marketing_disabled',
                    $message->category === 'transactional' && ! $settings->transactional_enabled => 'transactional_disabled',
                    ! $party || $party->status !== 'active' => 'party_inactive_or_missing',
                    ! $consent || $consent->status !== 'granted' => 'consent_not_granted',
                    ! is_string($party->phone) || trim($party->phone) === '' || ! hash_equals(trim($party->phone), trim($recipient)) => 'recipient_phone_changed',
                    default => null,
                };

                if ($suppressionReason !== null) {
                    $messageText = 'ارسال پیامک به‌دلیل نبود رضایت معتبر یا غیرفعال‌شدن مجوز مخاطب متوقف شد.';

                    $updated = DB::table('sms_messages')
                        ->where('tenant_id', $message->tenant_id)
                        ->where('workspace_id', $message->workspace_id)
                        ->where('id', $messageId)
                        ->where('status', 'sending')
                        ->where('attempts', (int) $message->attempts + 1)
                        ->update([
                            'status' => 'failed',
                            'sending_at' => null,
                            'last_error' => $messageText,
                            'updated_at' => now(),
                        ]);

                    if ($updated !== 1) {
                        return null;
                    }

                    $this->audit(
                        (int) $message->tenant_id,
                        (int) $message->workspace_id,
                        $message->created_by === null ? null : (int) $message->created_by,
                        'sms.message.suppressed',
                        'sms_message',
                        $messageId,
                        [
                            'reason' => $suppressionReason,
                            'category' => (string) $message->category,
                            'party_id' => $message->party_id === null ? null : (int) $message->party_id,
                        ],
                    );

                    return null;
                }

                // Set this immediately before the external request. An exception
                // from here onward can mean the Provider accepted the message,
                // even if PHP never received or persisted its message ID.
                $providerDispatchStarted = true;

                $response = $this->provider->send(
                    $recipient,
                    (string) ($settings->sender_id ?: config('services.sms.sender_id', '')),
                    $body,
                    (string) $message->idempotency_key,
                );

                $providerMessageId = $response['provider_message_id'] ?? null;
                if (! is_string($providerMessageId) || trim($providerMessageId) === '') {
                    // A successful response without a durable external identifier
                    // cannot be safely correlated with a later delivery callback.
                    throw new SmsProviderException(
                        'Provider پاسخ موفق داد اما شناسه پیام قابل پیگیری برنگرداند.',
                        false,
                        'provider_message_id_missing',
                        isset($response['status_code']) ? (int) $response['status_code'] : null,
                        outcomeUnknown: true,
                    );
                }

                return $response;
            });

            if ($response === null) {
                return;
            }

            $providerMessageId = trim((string) $response['provider_message_id']);
            $response['provider_message_id'] = $providerMessageId;

            $providerIdAlreadyUsed = DB::table('sms_messages')
                ->where('provider_message_id', $providerMessageId)
                ->where('id', '<>', $messageId)
                ->exists();

            if ($providerIdAlreadyUsed) {
                throw new SmsProviderException(
                    'Provider شناسه‌ای را برگرداند که قبلاً به پیام دیگری متصل شده است؛ تعیین تکلیف دستی لازم است.',
                    false,
                    'provider_message_id_collision',
                    isset($response['status_code']) ? (int) $response['status_code'] : null,
                    outcomeUnknown: true,
                );
            }

            try {
                $updated = DB::table('sms_messages')
                    ->where('tenant_id', $message->tenant_id)
                    ->where('workspace_id', $message->workspace_id)
                    ->where('id', $messageId)
                    ->where('status', 'sending')
                    ->where('attempts', $attempt)
                    ->update([
                        'status' => 'sent',
                        'provider_message_id' => $providerMessageId,
                        'provider_status_code' => $response['status_code'],
                        'sending_at' => null,
                        'sent_at' => now(),
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
            } catch (QueryException $exception) {
                $databaseError = $exception->getMessage();
                $providerIdUniqueViolation = str_contains($databaseError, 'sms_provider_message_global_unique')
                    || str_contains($databaseError, 'UNIQUE constraint failed: sms_messages.provider_message_id');

                if (! $providerIdUniqueViolation) {
                    throw $exception;
                }

                // The global unique index closes the race between the
                // preflight query and another Workspace persisting the same ID.
                throw new SmsProviderException(
                    'Provider شناسه‌ای را برگرداند که هم‌زمان به پیام دیگری متصل شد؛ تعیین تکلیف دستی لازم است.',
                    false,
                    'provider_message_id_collision',
                    isset($response['status_code']) ? (int) $response['status_code'] : null,
                    $exception,
                    outcomeUnknown: true,
                );
            }

            if ($updated !== 1) {
                return;
            }

            $providerMessageId = $response['provider_message_id'] ?? null;
            if (is_string($providerMessageId) && $providerMessageId !== '') {
                // Apply immediately after the provider ID is durable; the queued
                // job is a retry path for transient failures.
                $this->applyDeliveryReport($providerMessageId);
                ApplySmsDeliveryReportJob::dispatch($providerMessageId);
            }

            $this->audit(
                (int) $message->tenant_id,
                (int) $message->workspace_id,
                $message->created_by === null ? null : (int) $message->created_by,
                'sms.message.sent',
                'sms_message',
                $messageId,
                [
                    'attempt' => $attempt,
                    'provider_status_code' => $response['status_code'],
                ],
            );
        } catch (Throwable $exception) {
            $providerFailure = $exception instanceof SmsProviderException
                ? $exception
                : null;
            // Unknown internal/network exceptions remain retryable; concrete
            // provider errors carry an explicit permanent/transient decision.
            $retryable = $providerFailure?->retryable ?? true;
            $outcomeUnknown = $providerFailure?->outcomeUnknown ?? $providerDispatchStarted;
            $idempotencySupported = config('services.sms.idempotency_supported') === true;
            $providerStatus = $providerFailure?->httpStatus
                ?? (method_exists($exception, 'response')
                    ? (int) ($exception->response()?->status() ?? 0)
                    : null);
            $errorCode = $providerFailure?->errorCode ?? 'provider_or_internal_error';
            $requiresReview = $outcomeUnknown
                && (! $idempotencySupported
                    || in_array($errorCode, ['provider_message_id_missing', 'provider_message_id_collision'], true));
            $terminal = ! $retryable || $attempt >= 4;
            $targetStatus = $requiresReview ? 'unknown' : ($terminal ? 'failed' : 'retrying');
            $safeMessage = $requiresReview
                ? 'نتیجه ارسال از Provider مشخص نیست؛ برای جلوگیری از ارسال تکراری، تلاش خودکار متوقف شد و بررسی دستی لازم است.'
                : ($providerFailure?->getMessage() ?? 'خطای موقت یا داخلی در ارسال پیامک رخ داد.');

            $updated = DB::table('sms_messages')
                ->where('tenant_id', $message->tenant_id)
                ->where('workspace_id', $message->workspace_id)
                ->where('id', $messageId)
                ->where('status', 'sending')
                ->where('attempts', $attempt)
                ->update([
                    'status' => $targetStatus,
                    'sending_at' => null,
                    'provider_status_code' => $providerStatus,
                    'last_error' => mb_substr($safeMessage, 0, 500),
                    'updated_at' => now(),
                ]);

            // A stale worker whose lease has been replaced must not trigger
            // another queue retry or overwrite the newer attempt.
            if ($updated !== 1) {
                return;
            }

            if ($requiresReview) {
                $this->audit(
                    (int) $message->tenant_id,
                    (int) $message->workspace_id,
                    $message->created_by === null ? null : (int) $message->created_by,
                    'sms.message.outcome_unknown',
                    'sms_message',
                    $messageId,
                    [
                        'attempt' => $attempt,
                        'error_code' => $errorCode,
                        'provider_status_code' => $providerStatus,
                        'automatic_retry_blocked' => true,
                    ],
                );

                return;
            }

            if ($terminal) {
                $this->audit(
                    (int) $message->tenant_id,
                    (int) $message->workspace_id,
                    $message->created_by === null ? null : (int) $message->created_by,
                    'sms.message.failed',
                    'sms_message',
                    $messageId,
                    [
                        'attempt' => $attempt,
                        'error_code' => $errorCode,
                        'provider_status_code' => $providerStatus,
                        'retryable' => $retryable,
                    ],
                );

                return;
            }

            throw $exception;
        }
    }

    /**
     * Mark a stale in-flight message as outcome-unknown when the Provider
     * cannot guarantee idempotent creation. This intentionally never resends.
     */
    public function markOutcomeUnknown(
        int $messageId,
        \DateTimeInterface $sendingStaleBefore,
        \DateTimeInterface $retryStaleBefore,
    ): bool {
        return DB::transaction(function () use ($messageId, $sendingStaleBefore, $retryStaleBefore): bool {
            $message = DB::table('sms_messages')
                ->where('id', $messageId)
                ->lockForUpdate()
                ->first();

            if (! $message) {
                return false;
            }

            $staleSending = $message->status === 'sending'
                && $message->sending_at !== null
                && Carbon::parse($message->sending_at)->lessThanOrEqualTo($sendingStaleBefore);
            $staleRetrying = $message->status === 'retrying'
                && Carbon::parse($message->updated_at)->lessThanOrEqualTo($retryStaleBefore);

            if (! $staleSending && ! $staleRetrying) {
                return false;
            }

            $updated = DB::table('sms_messages')
                ->where('tenant_id', $message->tenant_id)
                ->where('workspace_id', $message->workspace_id)
                ->where('id', $messageId)
                ->where('status', $message->status)
                ->where('attempts', (int) $message->attempts)
                ->update([
                    'status' => 'unknown',
                    'sending_at' => null,
                    'last_error' => 'نتیجه ارسال از Provider قابل تأیید نیست؛ برای جلوگیری از ارسال تکراری، ارسال خودکار متوقف شد. ابتدا وضعیت را در پنل Provider بررسی کنید.',
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                return false;
            }

            $this->audit(
                (int) $message->tenant_id,
                (int) $message->workspace_id,
                $message->created_by === null ? null : (int) $message->created_by,
                'sms.message.outcome_unknown',
                'sms_message',
                $messageId,
                [
                    'attempt' => (int) $message->attempts,
                    'provider_status_code' => $message->provider_status_code === null
                        ? null
                        : (int) $message->provider_status_code,
                    'automatic_retry_blocked' => true,
                ],
            );

            return true;
        }, attempts: 3);
    }

    /**
     * Resolve an ambiguous provider result after an operator has checked the
     * provider console. This records a decision only; it never sends a message.
     *
     * @param  'sent'|'delivered'|'failed'  $resolution
     */
    public function resolveUnknownOutcome(
        int $workspaceId,
        int $messageId,
        User $actor,
        string $resolution,
        string $reason,
        ?string $providerMessageId = null,
    ): void {
        if (! in_array($resolution, ['sent', 'delivered', 'failed'], true)) {
            throw ValidationException::withMessages([
                'resolution' => 'نتیجه بررسی باید ارسال‌شده، تحویل‌شده یا عدم پذیرش باشد.',
            ]);
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'شرح بررسی باید بین ۱۰ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $providerMessageId = $providerMessageId !== null
            ? trim($providerMessageId)
            : null;
        if ($providerMessageId === '') {
            $providerMessageId = null;
        }

        if ($providerMessageId !== null && mb_strlen($providerMessageId) > 120) {
            throw ValidationException::withMessages([
                'provider_message_id' => 'شناسه Provider نباید بیشتر از ۱۲۰ نویسه باشد.',
            ]);
        }

        if (in_array($resolution, ['sent', 'delivered'], true) && $providerMessageId === null) {
            throw ValidationException::withMessages([
                'provider_message_id' => 'برای تأیید ارسال یا تحویل، شناسه پیام در Provider الزامی است.',
            ]);
        }

        DB::transaction(function () use (
            $workspaceId,
            $messageId,
            $actor,
            $resolution,
            $reason,
            $providerMessageId,
        ): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $message = DB::table('sms_messages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $messageId)
                ->lockForUpdate()
                ->first();

            if (! $message || $message->status !== 'unknown') {
                throw ValidationException::withMessages([
                    'message' => 'فقط پیامک دارای نتیجه نامشخص قابل تعیین تکلیف دستی است.',
                ]);
            }

            if ($providerMessageId !== null) {
                $providerIdUsed = DB::table('sms_messages')
                    ->where('provider_message_id', $providerMessageId)
                    ->where('id', '<>', $messageId)
                    ->exists();

                if ($providerIdUsed) {
                    throw ValidationException::withMessages([
                        'provider_message_id' => 'این شناسه Provider قبلاً به پیام دیگری متصل شده است.',
                    ]);
                }
            }

            $now = now();
            $updated = DB::table('sms_messages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $messageId)
                ->where('status', 'unknown')
                ->update([
                    'status' => $resolution,
                    'provider_message_id' => $providerMessageId ?? $message->provider_message_id,
                    'sent_at' => in_array($resolution, ['sent', 'delivered'], true)
                        ? ($message->sent_at ?? $now)
                        : $message->sent_at,
                    'delivered_at' => $resolution === 'delivered' ? $now : $message->delivered_at,
                    'last_error' => null,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'message' => 'وضعیت پیامک هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'sms.message.outcome_manually_resolved',
                'sms_message',
                $messageId,
                [
                    'resolution' => $resolution,
                    'reason' => $reason,
                    'provider_message_id_supplied' => $providerMessageId !== null,
                    'previous_status' => 'unknown',
                ],
            );
        }, attempts: 3);
    }

    public function markFailed(int $messageId, string $reason): void
    {
        DB::transaction(function () use ($messageId, $reason): void {
            $message = DB::table('sms_messages')
                ->where('id', $messageId)
                ->lockForUpdate()
                ->first();

            // The queue's failed hook can run after a recovery worker was
            // queued. Only the exhausted final retry may mark a retrying row.
            if (! $message || $message->status !== 'retrying' || (int) $message->attempts < 4) {
                return;
            }

            $updated = DB::table('sms_messages')
                ->where('tenant_id', $message->tenant_id)
                ->where('workspace_id', $message->workspace_id)
                ->where('id', $messageId)
                ->where('status', 'retrying')
                ->where('attempts', (int) $message->attempts)
                ->update([
                    'status' => 'failed',
                    'sending_at' => null,
                    'last_error' => mb_substr($reason, 0, 500),
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                return;
            }

            $this->audit(
                (int) $message->tenant_id,
                (int) $message->workspace_id,
                $message->created_by === null ? null : (int) $message->created_by,
                'sms.message.failed',
                'sms_message',
                $messageId,
            );
        });
    }

    public function recordDeliveryReport(string $providerMessageId, bool $delivered, ?int $statusCode = null): void
    {
        $status = $delivered ? 'delivered' : 'failed';
        $dispatch = false;

        DB::transaction(function () use ($providerMessageId, $status, $statusCode, &$dispatch): void {
            DB::table('sms_delivery_reports')->insertOrIgnore([
                'provider_message_id' => $providerMessageId,
                'status' => $status,
                'provider_status_code' => $statusCode,
                'received_at' => now(),
                'applied_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $report = DB::table('sms_delivery_reports')
                ->where('provider_message_id', $providerMessageId)
                ->lockForUpdate()
                ->first();

            if (! $report) {
                return;
            }

            // Delivery is terminal and takes precedence over a delayed failure.
            if ($report->status === 'delivered' && $status === 'failed') {
                // A delivered callback is terminal. If its first application
                // has not completed yet, let this request finish that work.
                $dispatch = $report->applied_at === null;

                return;
            }

            // Exact replays do not create a new application/audit cycle. They
            // may, however, finish the first application if it is still pending.
            if ($report->status === $status) {
                $dispatch = $report->applied_at === null;

                return;
            }

            DB::table('sms_delivery_reports')
                ->where('id', $report->id)
                ->update([
                    'status' => $status,
                    'provider_status_code' => $statusCode,
                    'received_at' => now(),
                    'applied_at' => null,
                    'updated_at' => now(),
                ]);

            $dispatch = true;
        });

        if ($dispatch) {
            // Callback may arrive before the send response persists its provider
            // ID. Applying here handles already-sent messages; deliver() applies
            // it again after the ID is saved when this was an early callback.
            $this->applyDeliveryReport($providerMessageId);
            ApplySmsDeliveryReportJob::dispatch($providerMessageId);
        }
    }

    /**
     * Apply a signed provider callback after the outbound send has persisted
     * the provider message ID. Early callbacks remain pending until this runs.
     */
    public function applyDeliveryReport(string $providerMessageId): void
    {
        DB::transaction(function () use ($providerMessageId): void {
            $report = DB::table('sms_delivery_reports')
                ->where('provider_message_id', $providerMessageId)
                ->lockForUpdate()
                ->first();

            if (! $report || $report->applied_at !== null) {
                return;
            }

            // Provider message IDs are stored with Tenant/Workspace scope on
            // outbound messages. A callback has no trusted Tenant selector, so
            // never apply it unless the ID resolves to exactly one message.
            $matchingMessages = DB::table('sms_messages')
                ->where('provider_message_id', $providerMessageId)
                ->orderBy('id')
                ->lockForUpdate()
                ->limit(2)
                ->get();

            if ($matchingMessages->count() !== 1) {
                return;
            }

            $message = $matchingMessages->first();

            if (! in_array($message->status, ['sent', 'failed', 'delivered', 'unknown'], true)) {
                return;
            }

            $status = $report->status === 'delivered' ? 'delivered' : 'failed';

            if ($message->status === 'delivered' || $message->status === $status) {
                DB::table('sms_delivery_reports')
                    ->where('id', $report->id)
                    ->whereNull('applied_at')
                    ->update(['applied_at' => now(), 'updated_at' => now()]);

                return;
            }

            $updated = DB::table('sms_messages')
                ->where('tenant_id', $message->tenant_id)
                ->where('workspace_id', $message->workspace_id)
                ->where('id', $message->id)
                ->whereIn('status', ['sent', 'failed', 'unknown'])
                ->update([
                    'status' => $status,
                    'provider_status_code' => $report->provider_status_code,
                    'delivered_at' => $status === 'delivered' ? now() : null,
                    'sending_at' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                return;
            }

            DB::table('sms_delivery_reports')
                ->where('id', $report->id)
                ->whereNull('applied_at')
                ->update(['applied_at' => now(), 'updated_at' => now()]);

            $this->audit(
                (int) $message->tenant_id,
                (int) $message->workspace_id,
                null,
                'sms.message.'.$status,
                'sms_message',
                (int) $message->id,
                ['provider_status_code' => $report->provider_status_code],
            );
        });
    }
}
