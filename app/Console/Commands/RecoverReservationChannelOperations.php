<?php

namespace App\\Console\\Commands;

use App\\Jobs\\ProcessReservationChannelOperation;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

final class RecoverReservationChannelOperations extends Command
{
    protected $signature = 'reservation-channels:recover-operations {--limit=100}';

    protected $description = 'Re-dispatch due and stale reservation channel operations.';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $staleBefore = now()->subMinutes(15);
        $ids = DB::table('reservation_channel_operations')
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($due): void {
                    $due->whereIn('status', ['queued', 'retrying'])
                        ->where(function ($available): void {
                            $available->whereNull('available_at')
                                ->orWhere('available_at', '<=', now());
                        });
                })->orWhere(function ($stale) use ($staleBefore): void {
                    $stale->where('status', 'processing')
                        ->whereNotNull('processing_at')
                        ->where('processing_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            ProcessReservationChannelOperation::dispatch((int) $id);
        }

        $this->info('Dispatched '.$ids->count().' reservation channel operation(s).');

        return self::SUCCESS;
    }
}
