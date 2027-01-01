<?php

namespace App\Services\DataExchange;

/**
 * An import adapter may require a domain permission in addition to the
 * standard operations.manage permission enforced by DataImportService.
 */
interface PermissionAwareImportAdapter
{
    public function requiredPermission(): string;
}
