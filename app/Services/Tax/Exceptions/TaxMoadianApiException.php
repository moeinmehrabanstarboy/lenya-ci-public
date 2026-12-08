<?php

namespace App\Services\Tax\Exceptions;

use RuntimeException;

final class TaxMoadianApiException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $requestTraceId,
        string $message,
    ) {
        parent::__construct($message);
    }
}
