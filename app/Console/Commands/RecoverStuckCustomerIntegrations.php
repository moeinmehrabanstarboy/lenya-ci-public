<?php

namespace App\Console\Commands;

use App\Jobs\ApplySmsDeliveryReportJob;
use App\Jobs\PrepareDataImportJob;
use App\Jobs\ProcessDataImportJob;
use App\Jobs\SendSmsJob;
use App\Jobs\SendWebhookDeliveryJob;
use App\Services\DataExchange\DataImportService;
use App\Services\Integrations\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

final class RecoverStuckCustomerIntegrations extends Command
{
    protected $signature = 'integrations:recover-stuck-deliveries {--limit=100}';

    protected $description = 'Recover stale SMS, webhook and data import workers';

    public function handle(SmsService $smsService): int
    {
        $limit = min(500, max(1, (int) $this->option('limit')));
        $deliveryStaleBefore = now()->subMinutes(15);
        // Keep the SMS queue's maximum backoff and 4500-second unique-job
        // lock alive before recovering a retrying row outside the queue.
        $smsRetryStaleBefore = now()->subMinutes(80);
        $importStaleBefore = now()->subHour();

        $sms = $this->recoverSms($deliveryStaleBefore, $smsRetryStaleBefore, $limit, $smsService);
        $webhooks = $this->recoverWebhooks($deliveryStaleBefore, $limit);
        $imports = $this->recoverImports($importStaleBefore, $limit);
        $reports = $this->recoverSmsDeliveryReports($limit);

        $this->info(
            "Requeued {$sms['requeued']} SMS, marked {$sms['unknown']} SMS for outcome review, "
            ."recovered {$webhooks} webhook, {$imports} import and {$reports} pending SMS report job(s)."
        );

        return self::SUCCESS;
    }

    private function recoverSmsDeliveryReports(int $limit): int
    {
        $providerMessageIds = DB::table('sms_delivery_reports as reports')
            ->whereNull('reports.applied_at')
            ->where('reports.received_at', '<=', now()->subSeconds(15))
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('sms_messages')
                    ->whereColumn('sms_messages.provider_message_id', 'reports.provider_message_id');
            })
            ->orderBy('reports.id')
            ->limit($limit)
            ->pluck('reports.provider_message_id');

        foreach ($providerMessageIds as $providerMessageId) {
            Bus::dispatch(new ApplySmsDeliveryReportJob((string) $providerMessageId));
        }

        return $providerMessageIds->count();
    }

    private function recoverSms(
        \DateTimeInterface $staleBefore,
        \DateTimeInterface $retryStaleBefore,
        int $limit,
        SmsService $smsService,
    ): array
    {
        $ids = DB::table('sms_messages')
            ->where(function ($query) use ($staleBefore, $retryStaleBefore): void {
                $query->where(function ($nested) use ($staleBefore): void {
                    $nested->where('status', 'sending')
                        ->whereNotNull('sending_at')
                        ->where('sending_at', '<=', $staleBefore);
                })->orWhere(function ($nested) use ($retryStaleBefore): void {
                    $nested->where('status', 'retrying')
                        ->where('updated_at', '<=', $retryStaleBefore);
                })->orWhere(function ($nested) use ($staleBefore): void {
                    // A queued row older than the recovery window has no
                    // worker owning it; its original after-commit dispatch
                    // may have been lost during a queue outage.
                    $nested->where('status', 'queued')
                        ->where('updated_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $recovered = 0;
        $unknown = 0;
        foreach ($ids as $id) {
            $recoveredId = DB::transaction(function () use ($id, $staleBefore, $retryStaleBefore): ?array {
                $message = DB::table('sms_messages')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $message) {
                    return null;
                }

                $staleSending = $message->status === 'sending'
                    && $message->sending_at !== null
                    && Carbon::parse($message->sending_at)->lessThanOrEqualTo($staleBefore);
                $staleRetrying = $message->status === 'retrying'
                    && Carbon::parse($message->updated_at)->lessThanOrEqualTo($retryStaleBefore);
                $staleQueued = $message->status === 'queued'
                    && Carbon::parse($message->updated_at)->lessThanOrEqualTo($staleBefore);

                if ($staleQueued) {
                    // A queued message has not crossed the provider boundary.
                    // Preserve its timestamp so a later tick can dispatch after
                    // any outstanding unique-job cache lock expires.
                    return ['dispatch' => (int) $message->id];
                }

                if (! $staleSending && ! $staleRetrying) {
                    return null;
                }

                if (config('services.sms.idempotency_supported') !== true) {
                    // The provider may have accepted the message before the
                    // worker lost its response. Without a provider guarantee,
                    // never send this uncertain message a second time.
                    return ['review' => (int) $message->id];
                }

                $updated = DB::table('sms_messages')
                    ->where('tenant_id', $message->tenant_id)
                    ->where('workspace_id', $message->workspace_id)
                    ->where('id', $message->id)
                    ->where('status', $message->status)
                    ->where('attempts', (int) $message->attempts)
                    ->update([
                        'status' => 'retrying',
                        'sending_at' => null,
                        'last_error' => 'Worker ارسال متوقف شده بود؛ ارسال مجدد با کلید Idempotency تضمین‌شده Provider در صف قرار گرفت.',
                        'updated_at' => now(),
                    ]);

                return $updated === 1 ? ['dispatch' => (int) $message->id] : null;
            });

            if (is_array($recoveredId) && isset($recoveredId['review'])) {
                if ($smsService->markOutcomeUnknown(
                    $recoveredId['review'],
                    $staleBefore,
                    $retryStaleBefore,
                )) {
                    $unknown++;
                }

                continue;
            }

            if (is_array($recoveredId) && isset($recoveredId['dispatch'])) {
                Bus::dispatch(new SendSmsJob($recoveredId['dispatch']));
                $recovered++;
            }
        }

        return ['requeued' => $recovered, 'unknown' => $unknown];
    }

    private function recoverWebhooks(\DateTimeInterface $staleBefore, int $limit): int
    {
        $ids = DB::table('api_webhook_deliveries')
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($nested) use ($staleBefore): void {
                    $nested->where('status', 'sending')
                        ->whereNotNull('sending_at')
                        ->where('sending_at', '<=', $staleBefore);
                })->orWhere(function ($nested): void {
                    $nested->where('status', 'retrying')
                        ->where(function ($due): void {
                            $due->whereNull('next_attempt_at')
                                ->orWhere('next_attempt_at', '<=', now());
                        });
                })->orWhere(function ($nested) use ($staleBefore): void {
                    $nested->where('status', 'queued')
                        ->where('updated_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $recovered = 0;
        foreach ($ids as $id) {
            $recoveredDelivery = DB::transaction(function () use ($id, $staleBefore): ?array {
                $delivery = DB::table('api_webhook_deliveries')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $delivery) {
                    return null;
                }

                $staleSending = $delivery->status === 'sending'
                    && $delivery->sending_at !== null
                    && Carbon::parse($delivery->sending_at)->lessThanOrEqualTo($staleBefore);
                $retryDue = $delivery->status === 'retrying'
                    && ($delivery->next_attempt_at === null || Carbon::parse($delivery->next_attempt_at)->lessThanOrEqualTo(now()));
                $staleQueued = $delivery->status === 'queued'
                    && Carbon::parse($delivery->updated_at)->lessThanOrEqualTo($staleBefore);

                if (! $staleSending && ! $retryDue && ! $staleQueued) {
                    return null;
                }

                $updated = DB::table('api_webhook_deliveries')
                    ->where('tenant_id', $delivery->tenant_id)
                    ->where('workspace_id', $delivery->workspace_id)
                    ->where('id', $delivery->id)
                    ->where('status', $delivery->status)
                    ->where('attempts', (int) $delivery->attempts)
                    ->where('manual_retry_count', (int) $delivery->manual_retry_count)
                    ->update([
                        'status' => 'retrying',
                        'sending_at' => null,
                        'next_attempt_at' => now(),
                        'last_error' => 'Worker تحویل متوقف شده بود؛ ارسال مجدد با همان کلید Idempotency در صف قرار گرفت.',
                        'updated_at' => now(),
                    ]);

                return $updated === 1
                    ? [
                        'id' => (int) $delivery->id,
                        'generation' => (int) $delivery->manual_retry_count,
                    ]
                    : null;
            });

            if ($recoveredDelivery !== null) {
                Bus::dispatch(new SendWebhookDeliveryJob(
                    $recoveredDelivery['id'],
                    $recoveredDelivery['generation'],
                ));
                $recovered++;
            }
        }

        return $recovered;
    }

    private function recoverImports(\DateTimeInterface $staleBefore, int $limit): int
    {
        $ids = DB::table('data_imports')
            ->whereIn('status', ['validating', 'processing'])
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($nested) use ($staleBefore): void {
                    $nested->whereNotNull('processing_at')
                        ->where('processing_at', '<=', $staleBefore);
                })->orWhere(function ($nested) use ($staleBefore): void {
                    $nested->whereNull('processing_at')
                        ->where('updated_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $recovered = 0;
        foreach ($ids as $id) {
            $status = DB::transaction(function () use ($id, $staleBefore): ?string {
                $import = DB::table('data_imports')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $import || ! in_array($import->status, ['validating', 'processing'], true)) {
                    return null;
                }

                $lastActivity = $import->processing_at !== null
                    ? Carbon::parse($import->processing_at)
                    : Carbon::parse($import->updated_at);

                if ($lastActivity->greaterThan($staleBefore)) {
                    return null;
                }

                $updated = DB::table('data_imports')
                    ->where('tenant_id', $import->tenant_id)
                    ->where('workspace_id', $import->workspace_id)
                    ->where('id', $import->id)
                    ->where('status', $import->status)
                    ->where('processing_token', $import->processing_token)
                    ->update([
                        'processing_at' => null,
                        'processing_token' => null,
                        'error_message' => DataImportService::RECOVERY_ERROR,
                        'updated_at' => now(),
                    ]);

                return $updated === 1 ? (string) $import->status : null;
            });

            if ($status === 'validating') {
                Bus::dispatch(new PrepareDataImportJob((int) $id));
                $recovered++;
            } elseif ($status === 'processing') {
                Bus::dispatch(new ProcessDataImportJob((int) $id));
                $recovered++;
            }
        }

        return $recovered;
    }
}
