<?php

namespace App\Ai\Core\Gateway;

use App\Models\AiConversation;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

class ConversationRuntimeGate
{
    public function acquire(AiConversation $conversation): ?Lock
    {
        $timeout = max(
            30,
            (int) config('ai.concurrency.lock_ttl_seconds', 180),
            (int) config('ai.runtime.timeout', 60) + 60,
        );
        $storeName = config('ai.concurrency.cache_store');
        $store = Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);
        $lock = $store->lock('lenya-ai:conversation:'.$conversation->getKey(), $timeout);

        return $lock->get() ? $lock : null;
    }
}
