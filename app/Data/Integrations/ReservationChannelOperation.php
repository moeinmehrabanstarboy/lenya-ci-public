<?php

namespace App\Data\Integrations;

use InvalidArgumentException;

final readonly class ReservationChannelOperation
{
    public const PULL_RESERVATIONS = 'reservations.pull';

    public const PUSH_AVAILABILITY = 'availability.push';

    public const PUSH_RATES = 'rates.push';

    public const CANCEL_RESERVATION = 'reservation.cancel';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $type,
        public int $tenantId,
        public int $workspaceId,
        public int $branchId,
        public string $idempotencyKey,
        public array $payload = [],
        /** @var array<string, string> plaintext provider credentials; memory-only */
        public array $credentials = [],
    ) {
        if (! in_array($type, self::supportedTypes(), true)) {
            throw new InvalidArgumentException('Unsupported reservation channel operation.');
        }

        if ($tenantId < 1 || $workspaceId < 1 || $branchId < 1) {
            throw new InvalidArgumentException('Reservation channel operations require a complete tenant, workspace and branch scope.');
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Reservation channel operations require a valid idempotency key.');
        }
    }

    /**
     * @return list<string>
     */
    public static function supportedTypes(): array
    {
        return [
            self::PULL_RESERVATIONS,
            self::PUSH_AVAILABILITY,
            self::PUSH_RATES,
            self::CANCEL_RESERVATION,
        ];
    }
}
