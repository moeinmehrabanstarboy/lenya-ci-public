<?php

namespace App\Services\Integrations;

use App\Contracts\Integrations\ReservationChannelAdapter;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Data\Integrations\ReservationChannelOperation;
use App\Exceptions\Integrations\ReservationChannelNotConfigured;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Throwable;

final class ReservationChannelRegistry
{
    public function __construct(
        private readonly Container $container,
        private readonly ConfigRepository $config,
        private readonly WorkspaceIntegrationCredentialService $credentialService,
    ) {}

    /**
     * @return array<string, ReservationChannelAdapter>
     */
    public function all(): array
    {
        $providers = $this->config->get('reservation_channels.providers', []);

        if (! is_array($providers)) {
            throw new LogicException('Reservation channel provider configuration must be an array.');
        }

        $adapters = [];

        foreach ($providers as $key => $adapterClass) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $key) !== 1) {
                throw new LogicException('Reservation channel provider key is invalid.');
            }

            if (! is_string($adapterClass) || $adapterClass === '') {
                throw new LogicException('A reservation channel adapter class is required.');
            }

            $adapter = $this->container->make($adapterClass);

            if (! $adapter instanceof ReservationChannelAdapter) {
                throw new LogicException('A reservation channel adapter does not implement its contract.');
            }

            if ($adapter->key() !== $key) {
                throw new LogicException('Reservation channel adapter key does not match its configured key.');
            }

            $capabilities = $adapter->capabilities();
            if (! array_is_list($capabilities)
                || count($capabilities) !== count(array_unique($capabilities))
                || array_diff($capabilities, ReservationChannelOperation::supportedTypes()) !== []) {
                throw new LogicException('A reservation channel advertises unsupported or duplicate capabilities.');
            }

            $adapters[$key] = $adapter;
        }

        return $adapters;
    }

    public function get(string $key): ReservationChannelAdapter
    {
        return $this->all()[$key]
            ?? throw new ReservationChannelNotConfigured('The requested reservation channel is not configured.');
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
