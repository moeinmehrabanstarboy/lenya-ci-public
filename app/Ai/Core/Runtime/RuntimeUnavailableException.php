<?php

namespace App\Ai\Core\Runtime;

use RuntimeException;

class RuntimeUnavailableException extends RuntimeException
{
    public function __construct(
        private readonly string $stableCode = 'runtime_unavailable',
    ) {
        parent::__construct($stableCode);
    }

    public function stableCode(): string
    {
        return $this->stableCode;
    }
}
