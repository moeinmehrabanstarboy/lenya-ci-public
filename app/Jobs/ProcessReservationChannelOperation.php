<?php

namespace App\Jobs;

use App\Services\Integrations\ReservationChannelOperationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessReservationChannelOperation implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return 'reservation-channel-operation:'.$this->operationId;
    }

    public function __construct(public readonly int $operationId) {}

    public function handle(ReservationChannelOperationService $operations): void
    {
        $operations->process($this->operationId);
    }
}
