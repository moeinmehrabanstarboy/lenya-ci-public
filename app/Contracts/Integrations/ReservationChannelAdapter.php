<?php

namespace App\Contracts\Integrations;

use App\Data\Integrations\ReservationChannelConnectionHealth;
use App\Data\Integrations\ReservationChannelOperation;
use App\Data\Integrations\ReservationChannelOperationResult;

interface ReservationChannelAdapter
{
    public function key(): string;

    /**
     * @return list<string>
     */
    public function capabilities(): array;

    /**
     * A provider may report connected only after an authenticated,
     * read-only connectivity probe has actually succeeded.
     */
    public function checkConnection(): ReservationChannelConnectionHealth;

    /**
     * Execute one normalized, tenant/workspace/branch-scoped operation.
     * Implementations must honor the idempotency key and return only safe
     * references and error codes, never raw provider response data.
     */
    public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult;
}
