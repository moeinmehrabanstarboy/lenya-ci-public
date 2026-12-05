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
            ->where('status', 'processing')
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
            ->limit(100)
            ->pluck('id');

        $recovered = 0;
        foreach ($ids as $id) {
            $didRecover = DB::transaction(function () use ($id, $staleBefore): bool {
                $export = DB::table('data_exports')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $export || $export->status !== 'processing') {
                    return false;
                }

                $lastActivity = $export->processing_at !== null
                    ? Carbon::parse($export->processing_at)
                    : Carbon::parse($export->updated_at);

                if ($lastActivity->greaterThan($staleBefore)) {
                    return false;
                }

                DB::table('data_exports')
                    ->where('tenant_id', $export->tenant_id)
                    ->where('workspace_id', $export->workspace_id)
                    ->where('id', $export->id)
                    ->update([
                        'status' => 'queued',
                        'processing_at' => null,
                        'processing_token' => null,
                        'error_message' => 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
                        'updated_at' => now(),
                    ]);

                Bus::dispatch(new CreateDataExportJob((int) $export->id));

                return true;
            });

            if ($didRecover) {
                $recovered++;
            }
        }

        $this->info("Recovered {$recovered} stalled export(s).");

        return self::SUCCESS;
    }
}
