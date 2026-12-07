<?php

namespace App\Console\Commands;

use App\Jobs\CreateDataExportJob;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

final class RecoverStuckDataExports extends Command
{
    protected $signature = 'data-exchange:recover-stuck-exports';

    protected $description = 'Requeue export builds whose worker lease expired';

    public function handle(): int
    {
        $staleBefore = now()->subHour();
        $ids = DB::table('data_exports')
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($processing) use ($staleBefore): void {
                    $processing->where('status', 'processing')
                        ->where(function ($activity) use ($staleBefore): void {
                            $activity->where(function ($timestamp) use ($staleBefore): void {
                                $timestamp->whereNotNull('processing_at')
                                    ->where('processing_at', '<=', $staleBefore);
                            })->orWhere(function ($timestamp) use ($staleBefore): void {
                                $timestamp->whereNull('processing_at')
                                    ->where('updated_at', '<=', $staleBefore);
                            });
                        });
                })->orWhere(function ($queued) use ($staleBefore): void {
                    // Initial after-commit dispatch can be lost while the
                    // database row remains queued. Recover only old,
                    // unclaimed rows so a fresh worker is never displaced.
                    $queued->where('status', 'queued')
                        ->whereNull('processing_token')
                        ->where('updated_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->limit(100)
            ->pluck('id');

        $recovered = 0;
        foreach ($ids as $id) {
            $didRecover = DB::transaction(function () use ($id, $staleBefore): bool {
                $export = DB::table('data_exports')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $export || ! in_array($export->status, ['queued', 'processing'], true)) {
                    return false;
                }

                if ($export->status === 'processing') {
                    $lastActivity = $export->processing_at !== null
                        ? Carbon::parse($export->processing_at)
                        : Carbon::parse($export->updated_at);

                    if ($lastActivity->greaterThan($staleBefore)) {
                        return false;
                    }
                } elseif ($export->processing_token !== null
                    || Carbon::parse($export->updated_at)->greaterThan($staleBefore)) {
                    return false;
                }

                $update = DB::table('data_exports')
                    ->where('tenant_id', $export->tenant_id)
                    ->where('workspace_id', $export->workspace_id)
                    ->where('id', $export->id)
                    ->where('status', $export->status);

                if ($export->status === 'processing') {
                    $update->where('processing_token', $export->processing_token);
                } else {
                    $update->whereNull('processing_token')
                        ->where('updated_at', $export->updated_at);
                }

                $changed = $update->update([
                    'status' => 'queued',
                    'processing_at' => null,
                    'processing_token' => null,
                    'error_message' => $export->status === 'processing'
                        ? 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.'
                        : 'Job خروجی در صف شروع نشد؛ سیستم ارسال مجدد آن را در صف قرار داد.',
                    'updated_at' => now(),
                ]);

                return $changed === 1;
            });

            if ($didRecover) {
                Bus::dispatch(new CreateDataExportJob((int) $id));
                $recovered++;
            }
        }

        $this->info("Recovered {$recovered} stalled export(s).");

        return self::SUCCESS;
    }
}
