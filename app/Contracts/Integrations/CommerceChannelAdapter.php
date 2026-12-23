<?php

namespace App\\Contracts\\Integrations;

use App\\Data\\Integrations\\CommerceChannelOperation;
use App\\Data\\Integrations\\CommerceChannelOperationResult;
use App\\Data\\Integrations\\IntegrationConnectionHealth;
use App\\Data\\Integrations\\IntegrationConnectionScope;

interface CommerceChannelAdapter
{
    public function key(): string;

    /** @return list<string> */
    public function capabilities(): array;

    /**
     * Provider health must be checked with credentials for the exact tenant
     * and Workspace supplied. Missing credentials must not report connected.
     */
    public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth;

    /**
     * Executes a normalized operation for the exact tenant/workspace/branch.
     * Write operations must honor the idempotency key and return only safe
     * references or error codes, never raw provider bodies or credentials.
     */
    public function execute(CommerceChannelOperation $operation): CommerceChannelOperationResult;
}
