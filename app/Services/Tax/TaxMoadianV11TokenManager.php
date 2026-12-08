<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Services\Tax\Protocol\TaxMoadianV11Client;
use App\Services\Tax\Protocol\TaxMoadianV11TokenResponseParser;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

final class TaxMoadianV11TokenManager
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly TaxMoadianV11Client $client,
        private readonly TaxMoadianV11TokenResponseParser $parser,
    ) {}

    public function tokenFor(
        Workspace $workspace,
        string $fiscalId,
        string $username,
        string $signingKeyReference,
        string $signatureKeyId,
    ): string {
        $tenant = $this->currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        if (! $lockedWorkspace->isBusiness()
            || trim($fiscalId) === ''
            || trim($username) === ''
            || trim($signingKeyReference) === '') {
            throw new RuntimeException('A business workspace, fiscal-memory identifier, username and signing-key reference are required.');
        }

        $cacheKey = $this->cacheKey(
            (int) $tenant->getKey(),
            (int) $lockedWorkspace->getKey(),
            $fiscalId,
            $username,
            $signingKeyReference,
            $signatureKeyId,
            (string) config('tax.self_tsp.environment', 'sandbox'),
            (string) config('tax.self_tsp.protocol_version', 'RC_TICS.IS_V1.1'),
        );

        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget($cacheKey);
            }
        }

        $response = $this->client->requestToken($username, $signingKeyReference, $signatureKeyId);
        $parsed = $this->parser->parse($response);
        $ttl = $parsed['expiresAt'] - time() - 60;

        if ($ttl < 1) {
            throw new RuntimeException('The Moadian access token does not have enough remaining lifetime to cache safely.');
        }

        Cache::put(
            $cacheKey,
            Crypt::encryptString($parsed['token']),
            now()->addSeconds($ttl),
        );

        return $parsed['token'];
    }

    public function forget(
        Workspace $workspace,
        string $fiscalId,
        string $username,
        string $signingKeyReference,
        string $signatureKeyId,
    ): void {
        $tenant = $this->currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        Cache::forget($this->cacheKey(
            (int) $tenant->getKey(),
            (int) $lockedWorkspace->getKey(),
            $fiscalId,
            $username,
            $signingKeyReference,
            $signatureKeyId,
            (string) config('tax.self_tsp.environment', 'sandbox'),
            (string) config('tax.self_tsp.protocol_version', 'RC_TICS.IS_V1.1'),
        ));
    }

    private function cacheKey(
        int $tenantId,
        int $workspaceId,
        string $fiscalId,
        string $username,
        string $signingKeyReference,
        string $signatureKeyId,
        string $environment,
        string $protocolVersion,
    ): string {
        $scope = implode('|', [
            $tenantId,
            $workspaceId,
            hash('sha256', $fiscalId),
            hash('sha256', $username),
            hash('sha256', $signingKeyReference),
            hash('sha256', $signatureKeyId),
            $environment,
            $protocolVersion,
        ]);

        return 'tax:moadian:token:'.hash('sha256', $scope);
    }
}
