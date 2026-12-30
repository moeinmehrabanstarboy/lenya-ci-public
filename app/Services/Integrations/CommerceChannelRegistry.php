<?php

namespace App\Services\Integrations;

use App\Contracts\Integrations\CommerceChannelAdapter;
use App\Data\Integrations\CommerceChannelOperation;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Exceptions\Integrations\CommerceChannelNotConfigured;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Throwable;

final class CommerceChannelRegistry
{
    public function __construct(
        private readonly Container $container,
        private readonly ConfigRepository $config,
        private readonly WorkspaceIntegrationCredentialService $credentialService,
    ) {}

    /** @return array<string, CommerceChannelAdapter> */
    public function all(): array
    {
        $providers = $this->config->get('commerce_channels.providers', []);

        if (! is_array($providers)) {
            throw new LogicException('Commerce channel provider configuration must be an array.');
        }

        $adapters = [];

        foreach ($providers as $key => $adapterClass) {
            if (! is_string($key)
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $key) !== 1
                || ! is_string($adapterClass)
                || $adapterClass === '') {
                throw new LogicException('Commerce channel provider registration is invalid.');
            }

            $adapter = $this->container->make($adapterClass);

            if (! $adapter instanceof CommerceChannelAdapter || $adapter->key() !== $key) {
                throw new LogicException('Commerce channel adapter does not match its registration.');
            }

            $capabilities = $adapter->capabilities();

            if (! array_is_list($capabilities)
                || count($capabilities) !== count(array_unique($capabilities))
                || array_diff($capabilities, CommerceChannelOperation::supportedTypes()) !== []) {
                throw new LogicException('Commerce channel advertises unsupported or duplicate capabilities.');
            }

            $adapters[$key] = $adapter;
        }

        return $adapters;
    }

    public function get(string $key): CommerceChannelAdapter
    {
        return $this->all()[$key]
            ?? throw new CommerceChannelNotConfigured('The requested commerce channel is not configured.');
    }

    /**
     * @return list<array{
     *   provider:string,
     *   state:string,
     *   checked_at:?string,
     *   reason_code:?string,
     *   capabilities:list<string>
     * }>
     */
    public function connectionOverview(IntegrationConnectionScope $scope): array
    {
        $overview = [];

        foreach ($this->all() as $key => $adapter) {
            try {
                $credentials = $this->credentialService->credentialsForProvider(
                    $scope->tenantId,
                    $scope->workspaceId,
                    $key,
                );

                if ($credentials === []) {
                    $health = new IntegrationConnectionHealth(
                        IntegrationConnectionHealth::NOT_CONFIGURED,
                        now()->toIso8601String(),
                        'credentials_missing',
                    );
                } else {
                    $providerScope = new IntegrationConnectionScope(
                        $scope->tenantId,
                        $scope->workspaceId,
                        $scope->branchId,
                        $credentials,
                    );
                    $health = $adapter->checkConnection($providerScope);
                }
            } catch (Throwable) {
                $health = new IntegrationConnectionHealth(
                    IntegrationConnectionHealth::UNKNOWN,
                    now()->toIso8601String(),
                    'health_check_failed',
                );
            }

            $overview[] = [
                'provider' => $key,
                'state' => $health->state,
                'checked_at' => $health->checkedAt,
                'reason_code' => $health->reasonCode,
                'capabilities' => $adapter->capabilities(),
            ];
        }

        return $overview;
    }
}
