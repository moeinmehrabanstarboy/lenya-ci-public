<?php

namespace App\Data\Integrations;

use InvalidArgumentException;

final readonly class CommerceChannelOperationResult
{
    public const SUCCEEDED = 'succeeded';

    public const RETRYABLE_FAILURE = 'retryable_failure';

    public const PERMANENT_FAILURE = 'permanent_failure';

    public const UNSUPPORTED = 'unsupported';

    public function __construct(
        public string $status,
        public ?string $externalReference = null,
        public ?string $nextCursor = null,
        public ?int $retryAfterSeconds = null,
        public ?string $errorCode = null,
        /** @var array<string, mixed>|null normalized settlement evidence; never persisted on the operation row */
        public ?array $settlementBatch = null,
        /** @var list<array<string, string>>|null normalized sales-order draft rows; imported as unposted local drafts */
        public ?array $salesOrderDraftRows = null,
    ) {
        if (! in_array($status, self::supportedStatuses(), true)) {
            throw new InvalidArgumentException('Unsupported commerce channel result status.');
        }

        if ($retryAfterSeconds !== null && $retryAfterSeconds < 0) {
            throw new InvalidArgumentException('Commerce retry delay cannot be negative.');
        }

        if ($errorCode !== null && preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $errorCode) !== 1) {
            throw new InvalidArgumentException('Commerce channel error code is not safe to persist.');
        }
    }

    /** @return list<string> */
    public static function supportedStatuses(): array
    {
        return [
            self::SUCCEEDED,
            self::RETRYABLE_FAILURE,
            self::PERMANENT_FAILURE,
            self::UNSUPPORTED,
        ];
    }

    public function succeeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }
}
