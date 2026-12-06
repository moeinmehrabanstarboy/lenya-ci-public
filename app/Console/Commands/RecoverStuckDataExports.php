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
                $query->where(function ($nested) use ($staleBefore): void {
                    $nested->where('status', 'processing')
                        ->where(function ($activity) use ($staleBefore): void {
                            $activity->where(function ($withLease) use ($staleBefore): void {
                                $withLease->whereNotNull('processing_at')
                                    ->where('processing_at', '<=', $staleBefore);
                            })->orWhere(function ($withoutLease) use ($staleBefore): void {
                                $withoutLease->whereNull('processing_at')
                                    ->where('updated_at', '<=', $staleBefore);
                            });
                        });
                })->orWhere(function ($nested) use ($staleBefore): void {
                    $nested->where('status', 'queued')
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

                    $updated = DB::table('data_exports')
                        ->where('tenant_id', $export->tenant_id)
                        ->where('workspace_id', $export->workspace_id)
                        ->where('id', $export->id)
                        ->where('status', 'processing')
                        ->where('processing_token', $export->processing_token)
                        ->update([
                            'status' => 'queued',
                            'processing_at' => null,
                            'processing_token' => null,
                            'error_message' => 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
                            'updated_at' => now(),
                        ]);

                    return $updated === 1;
                }

                // A queued row older than the recovery threshold indicates that
                // its initial after-commit dispatch was lost or never picked up.
                // Refresh the timestamp as a cooldown and dispatch the same export
                // ID; do not create a replacement record or artifact.
                $lastActivity = Carbon::parse($export->updated_at);
                if ($lastActivity->greaterThan($staleBefore)) {
                    return false;
                }

                return DB::table('data_exports')
                    ->where('tenant_id', $export->tenant_id)
                    ->where('workspace_id', $export->workspace_id)
                    ->where('id', $export->id)
                    ->where('status', 'queued')
                    ->where('updated_at', $export->updated_at)
                    ->where('processing_token', $export->processing_token)
                    ->update([
                        'updated_at' => now(),
                    ]) === 1;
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
