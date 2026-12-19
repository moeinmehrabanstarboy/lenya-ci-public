<?php

use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const NON_ACTIVITY_EVENT_KEYS = [
        'tenant.switched',
        'workspace.invitation.delivery_failed',
        'workspace.ownership_transfer.expired',
        'subscription.expired',
        'projects.document.integrity_failed',
        'branch.operation_transfer.rejected',
        'tax_invoice.profile.rejected',
        'payroll.run.correction.rejected',
        'projects.progress.rejected',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('activity_timezone', 64)->nullable();
        });

        Schema::create('user_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_audit_event_id')
                ->constrained('audit_events')
                ->restrictOnDelete();
            $table->string('event_key', 80);
            $table->string('timezone', 64);
            $table->date('activity_date');
            $table->timestamp('occurred_at');
            $table->char('dedupe_key', 64);
            $table->timestamps();

            $table->unique('source_audit_event_id', 'user_activity_source_audit_unique');
            $table->unique('dedupe_key', 'user_activity_dedupe_unique');
            $table->index(['user_id', 'tenant_id', 'activity_date', 'id'], 'user_activity_user_tenant_day_idx');
            $table->index(['user_id', 'tenant_id', 'event_key', 'activity_date'], 'user_activity_user_tenant_type_day_idx');
        });

        $this->backfillHistoricalEvents();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_events');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('activity_timezone');
        });
    }

    private function backfillHistoricalEvents(): void
    {
        $defaultTimezone = $this->resolveTimezone(
            (string) config('app.timezone', 'UTC'),
            'UTC',
        );

        DB::table('audit_events as audit')
            ->join('users as actor', 'actor.id', '=', 'audit.actor_user_id')
            ->whereNotNull('audit.actor_user_id')
            ->whereNotIn('audit.event_key', self::NON_ACTIVITY_EVENT_KEYS)
            ->select([
                'audit.id as source_audit_event_id',
                'audit.actor_user_id as user_id',
                'audit.tenant_id',
                'audit.event_key',
                'audit.subject_type',
                'audit.subject_id',
                'audit.occurred_at',
                'actor.activity_timezone',
            ])
            ->orderBy('audit.id')
            ->chunkById(500, function ($events) use ($defaultTimezone): void {
                $rows = [];

                foreach ($events as $event) {
                    $timezone = $this->resolveTimezone(
                        $event->activity_timezone,
                        $defaultTimezone,
                    );
                    $instant = CarbonImmutable::parse(
                        (string) $event->occurred_at,
                        $defaultTimezone,
                    )->utc();

                    $dedupeKey = hash('sha256', implode('|', [
                        (string) $event->user_id,
                        (string) $event->tenant_id,
                        (string) $event->event_key,
                        (string) $event->subject_type,
                        (string) $event->subject_id,
                        $instant->format('Y-m-d H:i:s'),
                    ]));

                    $rows[] = [
                        'user_id' => (int) $event->user_id,
                        'tenant_id' => (int) $event->tenant_id,
                        'source_audit_event_id' => (int) $event->source_audit_event_id,
                        'event_key' => (string) $event->event_key,
                        'timezone' => $timezone,
                        'activity_date' => $instant->setTimezone($timezone)->toDateString(),
                        'occurred_at' => $instant->format('Y-m-d H:i:s'),
                        'dedupe_key' => $dedupeKey,
                        'created_at' => $instant->format('Y-m-d H:i:s'),
                        'updated_at' => $instant->format('Y-m-d H:i:s'),
                    ];
                }

                if ($rows !== []) {
                    DB::table('user_activity_events')->insertOrIgnore($rows);
                }
            }, 'audit.id', 'source_audit_event_id');
    }

    private function resolveTimezone(?string $timezone, string $fallback): string
    {
        foreach ([$timezone, $fallback, 'UTC'] as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }

            try {
                return (new \DateTimeZone($candidate))->getName();
            } catch (Exception) {
                // Use the next safe IANA timezone candidate.
            }
        }

        return 'UTC';
    }
};
