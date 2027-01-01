<?php

namespace App\Contracts\Integrations;

use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Data\Integrations\ReservationChannelOperation;
use App\Data\Integrations\ReservationChannelOperationResult;

interface ReservationChannelAdapter
{
    public function key(): string;

    /** @return list<string> */
    public function capabilities(): array;

    /** Health probes must use credentials belonging to the exact Workspace scope. */
    public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth;

    /** Executes a normalized Tenant/Workspace/Branch operation with idempotency. */
    public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult;
}
