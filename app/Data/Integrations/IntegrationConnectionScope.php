<?php

namespace App\\Data\\Integrations;

use InvalidArgumentException;

final readonly class IntegrationConnectionScope
{
    public function __construct(
        public int $tenantId,
        public int $workspaceId,
        public ?int $branchId = null,
    ) {
        if ($tenantId < 1 || $workspaceId < 1 || ($branchId !== null && $branchId < 1)) {
            throw new InvalidArgumentException('Integration connection scope must contain valid tenant and workspace IDs and an optional valid branch ID.');
        }
    }
}
