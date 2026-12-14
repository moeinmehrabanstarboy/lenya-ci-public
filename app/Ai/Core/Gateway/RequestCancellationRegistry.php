<?php

namespace App\Ai\Core\Gateway;

use Illuminate\Support\Facades\Cache;

class RequestCancellationRegistry
{
    public function request(string $requestId): void
    {
        $ttl = max(60, (int) config('ai.runtime.timeout', 60) + 30);

        $this->store()->put($this->key($requestId), true, now()->addSeconds($ttl));
    }

    public function isRequested(string $requestId): bool
    {
        return $this->store()->get($this->key($requestId)) === true;
    }

    public function forget(string $requestId): void
    {
        $this->store()->forget($this->key($requestId));
    }

    private function key(string $requestId): string
    {
        return 'lenya-ai:requests:cancel:'.$requestId;
    }

    private function store()
    {
        $storeName = config('ai.concurrency.cache_store');

        return Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);
    }
}
