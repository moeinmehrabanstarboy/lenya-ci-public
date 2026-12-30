<?php

namespace App\Data\Integrations;

use InvalidArgumentException;

final readonly class ReservationChannelConnectionHealth
{
    public const CONNECTED = 'connected';

    public const DEGRADED = 'degraded';

    public const DISCONNECTED = 'disconnected';

    public const NOT_CONFIGURED = 'not_configured';

    public const UNKNOWN = 'unknown';

    public function __construct(
        public string $state,
        public ?string $checkedAt = null,
        public ?string $reasonCode = null,
    ) {
        if (! in_array($state, self::supportedStates(), true)) {
            throw new InvalidArgumentException('Unsupported reservation channel connection state.');
        }

        if ($reasonCode !== null && preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $reasonCode) !== 1) {
            throw new InvalidArgumentException('Reservation channel reason code is not safe to expose.');
        }

        if ($checkedAt !== null && strtotime($checkedAt) === false) {
            throw new InvalidArgumentException('Reservation channel check timestamp is invalid.');
        }
    }

    /**
     * @return list<string>
     */
    public static function supportedStates(): array
    {
        return [
            self::CONNECTED,
            self::DEGRADED,
            self::DISCONNECTED,
            self::NOT_CONFIGURED,
            self::UNKNOWN,
        ];
    }
}
