<?php

namespace App\Data\Integrations;

use InvalidArgumentException;

final readonly class CommerceChannelOperation
{
    public const PUBLISH_CATALOG = 'catalog.publish';
    public const PUBLISH_INVENTORY = 'inventory.publish';
    public const PULL_ORDERS = 'orders.pull';
    public const CANCEL_ORDER = 'orders.cancel';
    public const REFUND_ORDER = 'orders.refund';
    public const PULL_SETTLEMENTS = 'settlements.pull';

    /** @param array<string, mixed> $payload */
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
            throw new InvalidArgumentException('Unsupported commerce channel operation.');
        }

        if ($tenantId < 1 || $workspaceId < 1 || $branchId < 1) {
            throw new InvalidArgumentException('Commerce channel operations require complete tenant, workspace and branch scope.');
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Commerce channel operations require a valid idempotency key.');
        }
    }

    /** @return list<string> */
    public static function supportedTypes(): array
    {
        return [
            self::PUBLISH_CATALOG,
            self::PUBLISH_INVENTORY,
            self::PULL_ORDERS,
            self::CANCEL_ORDER,
            self::REFUND_ORDER,
            self::PULL_SETTLEMENTS,
        ];
    }
}
