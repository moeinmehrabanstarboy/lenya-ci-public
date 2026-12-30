<?php

namespace App\Services\Integrations;

use RuntimeException;
use Throwable;

final class SmsProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable,
        public readonly string $errorCode,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
        public readonly bool $outcomeUnknown = false,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
