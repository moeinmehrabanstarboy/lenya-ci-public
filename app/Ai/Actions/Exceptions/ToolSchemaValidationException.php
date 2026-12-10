<?php

namespace App\Ai\Actions\Exceptions;

use InvalidArgumentException;

final class ToolSchemaValidationException extends InvalidArgumentException
{
    /** @param array<string, string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('The supplied value does not match the registered tool schema.');
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
