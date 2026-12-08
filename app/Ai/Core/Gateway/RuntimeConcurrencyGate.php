<?php

namespace App\\Ai\\Core\\Gateway;

use Illuminate\\Contracts\\Cache\\Lock;
use Illuminate\\Support\\Facades\\Cache;

class RuntimeConcurrencyGate
{
    public function acquire(): ?Lock
    {
        $maximum = max(1, (int) config('ai.concurrency.max_requests', 200));
        $timeout = max(30, (int) config('ai.concurrency.lock_ttl_seconds', 180));
        $storeName = config('ai.concurrency.cache_store');
        $store = Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);
        $cursor = (int) $store->increment('lenya-ai:runtime:slot-cursor');
        $start = $cursor % $maximum;

        for ($offset = 0; $offset < $maximum; $offset++) {
            $slot = ($start + $offset) % $maximum;
            $lock = $store->lock('lenya-ai:runtime:slot:'.$slot, $timeout);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }
}
