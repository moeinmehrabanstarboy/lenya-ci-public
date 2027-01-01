<?php

namespace Tests\Unit\Ai;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\IntentAwareAiContextProvider;
use App\Ai\Contracts\AiToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Orchestration\AiToolIntentMatcher;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use App\Ai\Flame\FlameExpressionToolProvider;
use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Tests\Support\FakeAiToolProvider;
use Tests\TestCase;

class AiExtensionRegistryTest extends TestCase
{
    public function test_optional_extension_discovery_handles_the_integrated_provider_set(): void
    {
        $trustedContext = $this->trustedContext('workspace');
        $registry = app(AiExtensionRegistry::class);

        $contexts = $registry->context($trustedContext);
        $definitions = $registry->toolDefinitions($trustedContext);
        $voices = $registry->voiceProviders();
        $counts = $registry->counts();

        $this->assertIsArray($contexts);
        $this->assertIsArray($definitions);
        $this->assertIsArray($voices);
        $this->assertIsArray($counts);
        $this->assertContains(
            FlameExpressionToolProvider::TOOL_KEY,
            array_column($definitions, 'key'),
        );
        $this->assertGreaterThan(0, $counts['context']);
        $this->assertGreaterThan(0, $counts['tools']);
        $this->assertGreaterThanOrEqual(0, $counts['voice']);
        $this->assertSame(
            count(array_filter(
                $this->taggedServices('lenya.ai.context-providers'),
                static fn ($provider): bool => $provider instanceof AiContextProvider,
            )),
            $counts['context'],
        );
        $this->assertSame(
            count(array_filter(
                $this->taggedServices('lenya.ai.tool-providers'),
                static fn ($provider): bool => $provider instanceof AiToolProvider,
            )),
            $counts['tools'],
        );
    }

    public function test_default_tool_catalog_limits_cover_the_registered_application_inventory(): void
    {
        $this->assertGreaterThanOrEqual(143, (int) config('ai.max_tool_definitions'));
        $this->assertGreaterThanOrEqual(192000, (int) config('ai.max_tool_definitions_bytes'));
    }

    public function test_tool_catalog_can_expose_more_than_thirty_two_registered_capabilities(): void
    {
        config([
            'ai.max_tool_definitions' => 256,
            'ai.max_tool_definitions_bytes' => 250000,
        ]);

        $provider = new class implements AiToolProvider
        {
            public function definitions(array $trustedContext): array
            {
                $definitions = [];

                for ($index = 1; $index <= 40; $index++) {
                    $definitions[] = [
                        'key' => sprintf('test.application.capability.%02d', $index),
                        'description' => 'Read a bounded, authorized application capability for a regression test.',
                        'operation' => 'read',
                        'requires_approval' => false,
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [],
                            'required' => [],
                        ],
                    ];
                }

                return $definitions;
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                return [];
            }
        };

        $this->app->instance('test.ai.large-catalog-provider', $provider);
        $this->app->tag('test.ai.large-catalog-provider', 'lenya.ai.tool-providers');

        $trustedContext = $this->trustedContext('workspace');
        $registry = app(AiExtensionRegistry::class);
        $definitions = $registry->toolDefinitions($trustedContext);
        $keys = array_column($definitions, 'key');

        $this->assertGreaterThan(32, count($definitions));

        for ($index = 1; $index <= 40; $index++) {
            $this->assertContains(sprintf('test.application.capability.%02d', $index), $keys);
        }
    }


    public function test_inventory_tool_is_selected_before_unrelated_tools_under_a_global_catalog_limit(): void
    {
        config(['ai.max_tool_definitions' => 1, 'ai.max_tool_definitions_bytes' => 20000]);
        $provider = new class implements AiToolProvider {
            public function definitions(array $context): array
            {
                $schema = ['type' => 'object', 'properties' => [], 'required' => []];

                return [
                    ['key' => 'finance.report.read', 'description' => 'Read finance.', 'operation' => 'read', 'requires_approval' => false, 'parameters' => $schema],
                    ['key' => 'operations.inventory.adjust.create', 'description' => 'Prepare stock adjustment.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'store.inventory.balance.read', 'description' => 'Read authorized stock balances.', 'operation' => 'read', 'requires_approval' => false, 'parameters' => $schema],
                ];
            }

            public function preview(string $key, array $arguments, array $context): array { return []; }
        };
        $this->app->instance('test.ai.inventory-priority-provider', $provider);
        $this->app->tag('test.ai.inventory-priority-provider', 'lenya.ai.tool-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'گزارش موجودی انبار رو چک کن';
        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);

        $this->assertSame(['store.inventory.balance.read'], array_column($definitions, 'key'));
    }

    public function test_matching_inventory_write_is_prioritized_over_form_helper_under_catalog_limit(): void
    {
        config(['ai.max_tool_definitions' => 1, 'ai.max_tool_definitions_bytes' => 20000]);
        $provider = new class implements AiToolProvider {
            public function definitions(array $context): array
            {
                $schema = ['type' => 'object', 'properties' => [], 'required' => []];

                return [
                    ['key' => 'operations.inventory.transfer.create', 'description' => 'Prepare stock transfer.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'operations.inventory.adjust.create', 'description' => 'Prepare stock adjustment.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'forms.draft.create', 'description' => 'Create non-executing form draft.', 'operation' => 'write', 'requires_approval' => false, 'parameters' => $schema],
                ];
            }

            public function preview(string $key, array $arguments, array $context): array { return []; }
        };
        $this->app->instance('test.ai.form-priority-provider', $provider);
        $this->app->tag('test.ai.form-priority-provider', 'lenya.ai.tool-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'برای انبار یک اصلاح موجودی آماده کن';
        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);

        $this->assertSame(['operations.inventory.adjust.create'], array_column($definitions, 'key'));
    }


    public function test_inventory_transfer_intent_prioritizes_transfer_over_adjustment(): void
    {
        config([
            'ai.max_tool_definitions' => 1,
            'ai.max_tool_definitions_bytes' => 20000,
        ]);

        $provider = new class implements AiToolProvider {
            public function definitions(array $context): array
            {
                $schema = ['type' => 'object', 'properties' => [], 'required' => []];

                return [
                    ['key' => 'operations.inventory.adjust.create', 'description' => 'Prepare stock adjustment.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'operations.inventory.transfer.create', 'description' => 'Prepare stock transfer.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'operations.inventory.stocktake.record', 'description' => 'Record a stocktake.', 'operation' => 'write', 'requires_approval' => true, 'parameters' => $schema],
                    ['key' => 'forms.draft.create', 'description' => 'Create non-executing form draft.', 'operation' => 'write', 'requires_approval' => false, 'parameters' => $schema],
                ];
            }

            public function preview(string $key, array $arguments, array $context): array { return []; }
        };

        $this->app->instance('test.ai.inventory-transfer-provider', $provider);
        $this->app->tag('test.ai.inventory-transfer-provider', 'lenya.ai.tool-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'برای انبار انتقال موجودی را آماده کن';
        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);

        $this->assertSame(
            ['operations.inventory.transfer.create'],
            array_column($definitions, 'key'),
        );
    }

    public function test_preview_revalidates_only_the_cached_provider_for_current_access(): void
    {
        $provider = new class implements AiToolProvider {
            public int $definitionCalls = 0;

            public function definitions(array $context): array
            {
                $this->definitionCalls++;

                return [[
                    'key' => 'test.inventory.read',
                    'description' => 'Read test inventory.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
                ]];
            }

            public function preview(string $key, array $arguments, array $context): array
            {
                return ['ok' => true];
            }
        };
        $this->app->instance('test.ai.cached-provider', $provider);
        $this->app->tag('test.ai.cached-provider', 'lenya.ai.tool-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'inventory report';
        $registry = app(AiExtensionRegistry::class);
        $registry->toolDefinitions($context);
        $result = $registry->preview('test.inventory.read', [], $context);

        $this->assertSame(2, $provider->definitionCalls);
        $this->assertTrue($result['result']['ok']);
    }


    public function test_preview_rejects_a_tool_when_provider_revokes_access_after_catalog_build(): void
    {
        $provider = new class implements AiToolProvider {
            public bool $allowed = true;
            public int $previewCalls = 0;

            public function definitions(array $context): array
            {
                if (! $this->allowed) {
                    return [];
                }

                return [[
                    'key' => 'test.inventory.read',
                    'description' => 'Read test inventory.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
                ]];
            }

            public function preview(string $key, array $arguments, array $context): array
            {
                $this->previewCalls++;

                return ['ok' => true];
            }
        };

        $this->app->instance('test.ai.revoked-provider', $provider);
        $this->app->tag('test.ai.revoked-provider', 'lenya.ai.tool-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'inventory report';
        $registry = app(AiExtensionRegistry::class);
        $registry->toolDefinitions($context);
        $provider->allowed = false;

        try {
            $registry->preview('test.inventory.read', [], $context);
            $this->fail('A tool remained executable after its provider stopped authorizing it.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('unknown_tool', $exception->stableCode());
        }

        $this->assertSame(0, $provider->previewCalls);
    }

    public function test_intent_matcher_prioritizes_stock_read_and_excludes_write_tools_for_read_queries(): void
    {
        $matcher = new AiToolIntentMatcher;
        $definition = static fn (string $key, string $operation, bool $approval = false): array => [
            'key' => $key,
            'description' => 'Test capability.',
            'operation' => $operation,
            'requires_approval' => $approval,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];
        $catalog = [
            $definition('finance.report.read', 'read'),
            $definition('operations.inventory.adjust.create', 'write', true),
            $definition('store.reports.read', 'read'),
            $definition('store.inventory.read', 'read'),
        ];

        $prioritized = $matcher->prioritizeCatalog($catalog, 'گزارش موجودی انبار رو چک کن');
        $this->assertSame(['store.inventory.read', 'store.reports.read', 'finance.report.read', 'operations.inventory.adjust.create'], array_keys($prioritized));
        $selected = $matcher->selectRelevantToolDefinitions(array_values($prioritized), 'گزارش موجودی انبار رو چک کن');
        $this->assertSame(['store.inventory.read', 'store.reports.read'], array_column($selected, 'key'));
    }


    public function test_historical_inventory_transfer_mention_does_not_select_write_tools_or_fast_path(): void
    {
        $matcher = new AiToolIntentMatcher;
        $read = [
            'key' => 'store.inventory.read',
            'description' => 'Read current inventory balances.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];
        $transfer = [
            'key' => 'operations.inventory.transfer.create',
            'description' => 'Prepare an inventory transfer.',
            'operation' => 'write',
            'requires_approval' => true,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];
        $query = 'گزارش موجودی انبار بعد از انتقال قبلی را بررسی کن';

        $this->assertFalse($matcher->isSingleDomainInventorySnapshotRequest($query));
        $selected = $matcher->selectRelevantToolDefinitions([$transfer, $read], $query);

        $this->assertSame(['store.inventory.read'], array_column($selected, 'key'));
    }

    public function test_persian_multi_domain_matching_includes_finance_and_inventory_tools(): void
    {
        $matcher = new AiToolIntentMatcher;
        $definition = static fn (string $key): array => [
            'key' => $key,
            'description' => 'Test capability.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];
        $selected = $matcher->selectRelevantToolDefinitions([
            $definition('store.inventory.read'),
            $definition('finance.report.read'),
        ], 'درآمد و موجودی را با هم مقایسه کن');

        $this->assertSame(['store.inventory.read', 'finance.report.read'], array_column($selected, 'key'));
    }

    public function test_write_tool_selection_keeps_the_non_executing_form_helper(): void
    {
        config(['ai.runtime.max_tools_per_request' => 2]);
        $matcher = new AiToolIntentMatcher;
        $definition = static fn (string $key, bool $approval): array => [
            'key' => $key,
            'description' => 'Test capability.',
            'operation' => 'write',
            'requires_approval' => $approval,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];
        $selected = $matcher->selectRelevantToolDefinitions([
            $definition('operations.inventory.adjust.create', true),
            $definition('operations.inventory.transfer.create', true),
            $definition('forms.draft.create', false),
        ], 'برای انبار یک اصلاح موجودی آماده کن');

        $this->assertSame(['operations.inventory.adjust.create', 'forms.draft.create'], array_column($selected, 'key'));
    }


    public function test_inventory_snapshot_detector_accepts_only_single_domain_unfiltered_requests(): void
    {
        $matcher = new AiToolIntentMatcher;

        $this->assertTrue($matcher->isSingleDomainInventorySnapshotRequest('گزارش موجودی انبار رو چک کن'));
        $this->assertTrue($matcher->isSingleDomainInventorySnapshotRequest('وضعیت موجودی انبار را بررسی کن'));
        $this->assertTrue($matcher->isSingleDomainInventorySnapshotRequest('Check the inventory report'));

        $this->assertFalse($matcher->isSingleDomainInventorySnapshotRequest('گزارش موجودی انبار و درآمد فروش را مقایسه کن'));
        $this->assertFalse($matcher->isSingleDomainInventorySnapshotRequest('موجودی انبار را تغییر بده'));
        $this->assertFalse($matcher->isSingleDomainInventorySnapshotRequest('گزارش موجودی انبار امروز'));
        $this->assertFalse($matcher->isSingleDomainInventorySnapshotRequest('گزارش کامل انبار و خرید را بررسی کن'));
    }

    public function test_registered_tool_definitions_are_normalized_for_runtime_consumption(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $trustedContext = $this->trustedContext('workspace');
        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($trustedContext);
        $matching = array_values(array_filter(
            $definitions,
            static fn (array $definition): bool => $definition['key'] === 'workspace.create_report',
        ));

        $this->assertCount(1, $matching);
        $this->assertSame('object', $matching[0]['parameters']['type']);
        $this->assertTrue($matching[0]['requires_approval']);
        $this->assertFalse($matching[0]['parameters']['additionalProperties']);
    }

    public function test_tool_preview_uses_registered_provider_and_keeps_server_context(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $trustedContext = $this->trustedContext('workspace');
        $preview = app(AiExtensionRegistry::class)->preview(
            'workspace.create_report',
            ['period' => 'month'],
            $trustedContext,
        );

        $this->assertSame(1, $provider->previewCalls);
        $this->assertSame(42, data_get($preview, 'result.snapshot.workspace_id'));
        $this->assertFalse(data_get($preview, 'result.executed'));
        $this->assertTrue($preview['requires_approval']);
    }


    public function test_persian_stock_check_prioritizes_inventory_and_does_not_select_cheque_tools(): void
    {
        $definition = static fn (string $key, string $operation, bool $approval = false): array => [
            'key' => $key,
            'description' => 'A bounded test capability.',
            'operation' => $operation,
            'requires_approval' => $approval,
            'parameters' => [
                'type' => 'object',
                'properties' => [],
                'required' => [],
                'additionalProperties' => false,
            ],
        ];

        $catalog = [
            $definition('finance.report.read', 'read'),
            $definition('finance.cheques.aging.summary.read', 'read'),
            $definition('operations.inventory.read', 'read'),
            $definition('operations.inventory.adjust.create', 'write', true),
            $definition('store.reports.read', 'read'),
            $definition('store.inventory.read', 'read'),
        ];

        $matcher = new AiToolIntentMatcher;
        $input = 'گزارش موجودی انبار رو چک کن';
        $prioritized = $matcher->prioritizeCatalog($catalog, $input);

        $this->assertSame([
            'store.inventory.read',
            'operations.inventory.read',
            'store.reports.read',
            'finance.report.read',
            'finance.cheques.aging.summary.read',
            'operations.inventory.adjust.create',
        ], array_keys($prioritized));

        $selected = $matcher->selectRelevantToolDefinitions(array_values($prioritized), $input);
        $selectedKeys = array_column($selected, 'key');

        $this->assertSame([
            'store.inventory.read',
            'operations.inventory.read',
            'store.reports.read',
        ], $selectedKeys);
        $this->assertNotContains('finance.cheques.aging.summary.read', $selectedKeys);
        $this->assertNotContains('operations.inventory.adjust.create', $selectedKeys);
    }

    public function test_cheque_intent_requires_a_cheque_specific_phrase(): void
    {
        $definition = static fn (string $key): array => [
            'key' => $key,
            'description' => 'A bounded test capability.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];

        $matcher = new AiToolIntentMatcher;
        $catalog = [
            $definition('finance.cheques.aging.summary.read'),
            $definition('store.inventory.read'),
        ];

        $this->assertSame(
            ['store.inventory.read'],
            array_column($matcher->selectRelevantToolDefinitions($catalog, 'موجودی انبار رو چک کن'), 'key'),
        );
        $this->assertSame(
            ['finance.cheques.aging.summary.read'],
            array_column($matcher->selectRelevantToolDefinitions($catalog, 'سررسید چک‌های دریافتی را بررسی کن'), 'key'),
        );
    }

    public function test_second_inventory_catalog_limit_regression_keeps_the_exact_stock_tool(): void
    {
        config([
            'ai.max_tool_definitions' => 1,
            'ai.max_tool_definitions_bytes' => 20000,
        ]);

        $provider = new class implements AiToolProvider {
            public function definitions(array $trustedContext): array
            {
                $schema = [
                    'type' => 'object',
                    'properties' => [],
                    'required' => [],
                    'additionalProperties' => false,
                ];

                return [
                    [
                        'key' => 'finance.report.read',
                        'description' => 'Read a safe finance summary.',
                        'operation' => 'read',
                        'requires_approval' => false,
                        'parameters' => $schema,
                    ],
                    [
                        'key' => 'operations.inventory.adjust.create',
                        'description' => 'Prepare an inventory adjustment.',
                        'operation' => 'write',
                        'requires_approval' => true,
                        'parameters' => $schema,
                    ],
                    [
                        'key' => 'store.inventory.read',
                        'description' => 'Read authorized stock balances.',
                        'operation' => 'read',
                        'requires_approval' => false,
                        'parameters' => $schema,
                    ],
                ];
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                return [];
            }
        };

        $this->app->instance('test.ai.inventory-priority-provider', $provider);
        $this->app->tag('test.ai.inventory-priority-provider', 'lenya.ai.tool-providers');

        $trustedContext = $this->trustedContext('private');
        $trustedContext['user_message'] = 'گزارش موجودی انبار رو چک کن';

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($trustedContext);

        $this->assertSame(['store.inventory.read'], array_column($definitions, 'key'));
    }


    public function test_single_domain_inventory_snapshot_uses_the_safe_read_fast_path(): void
    {
        $definition = static fn (string $key, string $operation = 'read', bool $approval = false): array => [
            'key' => $key,
            'description' => 'A bounded test capability.',
            'operation' => $operation,
            'requires_approval' => $approval,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];

        $matcher = new AiToolIntentMatcher;
        $catalog = [
            $definition('store.inventory.read'),
            $definition('store.inventory.adjust.create', 'write', true),
        ];

        $this->assertSame(
            'store.inventory.read',
            $matcher->fastReadToolKey($catalog, 'گزارش موجودی انبار رو چک کن'),
        );
        $this->assertNull(
            $matcher->fastReadToolKey($catalog, 'گزارش موجودی انبار و درآمد فروش را مقایسه کن'),
        );
        $this->assertNull(
            $matcher->fastReadToolKey($catalog, 'موجودی انبار را تغییر بده'),
        );
        $this->assertNull(
            $matcher->fastReadToolKey([$definition('store.inventory.read', 'write', true)], 'گزارش موجودی انبار رو چک کن'),
        );
        $this->assertNull(
            $matcher->fastReadToolKey([$definition('store.reports.read')], 'گزارش موجودی انبار رو چک کن'),
        );
    }


    public function test_fast_inventory_read_rejects_date_and_branch_filters_without_matching_tool_inputs(): void
    {
        $matcher = new AiToolIntentMatcher;
        $definition = [
            'key' => 'store.inventory.read',
            'description' => 'Read stock balances.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => ['type' => 'object', 'properties' => [], 'required' => []],
        ];

        $this->assertNull($matcher->fastReadToolKey(
            [$definition],
            'گزارش موجودی انبار در ماه گذشته را بررسی کن',
        ));
        $this->assertNull($matcher->fastReadToolKey(
            [$definition],
            'گزارش موجودی انبار شعبه مرکزی را بررسی کن',
        ));
    }

    public function test_unknown_tool_preview_is_rejected(): void
    {
        $trustedContext = $this->trustedContext();
        $registry = app(AiExtensionRegistry::class);

        try {
            $registry->preview(
                'system.run_shell',
                ['command' => 'x'],
                $trustedContext,
            );
            $this->fail('An unregistered tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('unknown_tool', $exception->stableCode());
        }
    }

    public function test_duplicate_tool_keys_are_not_exposed_or_previewed(): void
    {
        $first = new FakeAiToolProvider;
        $second = new FakeAiToolProvider;
        $this->app->instance('test.ai.tool-provider.first', $first);
        $this->app->instance('test.ai.tool-provider.second', $second);
        $this->app->tag([
            'test.ai.tool-provider.first',
            'test.ai.tool-provider.second',
        ], 'lenya.ai.tool-providers');

        $trustedContext = $this->trustedContext('workspace');
        $registry = app(AiExtensionRegistry::class);
        $remainingDefinitions = $registry->toolDefinitions($trustedContext);
        $remainingKeys = array_column($remainingDefinitions, 'key');

        $this->assertNotContains('workspace.create_report', $remainingKeys);
        $this->assertSame(count($remainingKeys), count(array_unique($remainingKeys)));

        try {
            $registry->preview(
                'workspace.create_report',
                ['period' => 'month'],
                $trustedContext,
            );
            $this->fail('An ambiguous tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('ambiguous_tool', $exception->stableCode());
        }
    }

    public function test_model_tool_arguments_are_size_limited_before_provider_preview(): void
    {
        config(['ai.max_tool_arguments_bytes' => 256]);

        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');
        $trustedContext = $this->trustedContext('workspace');
        $registry = app(AiExtensionRegistry::class);

        try {
            $registry->preview(
                'workspace.create_report',
                ['period' => str_repeat('x', 300)],
                $trustedContext,
            );
            $this->fail('Oversized tool arguments were passed to a provider.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('tool_arguments_too_large', $exception->stableCode());
        }

        $this->assertSame(0, $provider->previewCalls);
    }


    public function test_intent_aware_context_providers_are_skipped_for_unrelated_messages(): void
    {
        $provider = new class implements AiContextProvider, IntentAwareAiContextProvider {
            public int $selectionChecks = 0;
            public int $buildCalls = 0;

            public function supportsContext(string $userMessage, string $conversationScope): bool
            {
                $this->selectionChecks++;

                return preg_match('/حافظه|یادت هست|remember|memory/iu', $userMessage) === 1;
            }

            public function buildContext(array $trustedContext): array
            {
                $this->buildCalls++;

                return ['memory_context' => ['items' => [['title' => 'allowed']]]];
            }
        };

        $this->app->instance('test.ai.intent-aware-context-provider', $provider);
        $this->app->tag('test.ai.intent-aware-context-provider', 'lenya.ai.context-providers');

        $context = $this->trustedContext('private');
        $context['user_message'] = 'سلام';
        $registry = app(AiExtensionRegistry::class);

        $registry->context($context);
        $this->assertSame(1, $provider->selectionChecks);
        $this->assertSame(0, $provider->buildCalls);

        $context['user_message'] = 'یادت هست درباره تنظیمات حافظه چه گفتم؟';
        $selectedContext = $registry->context($context);

        $this->assertSame(2, $provider->selectionChecks);
        $this->assertSame(1, $provider->buildCalls);
        $this->assertSame(
            'allowed',
            data_get($selectedContext, $provider::class.'.memory_context.items.0.title'),
        );
    }

    public function test_context_provider_output_is_namespaced(): void
    {
        $provider = new class implements AiContextProvider
        {
            public function buildContext(array $trustedContext): array
            {
                return [
                    'user_id' => 999,
                    'reference' => 'safe-to-treat-as-untrusted-data',
                ];
            }
        };

        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.context-providers');

        $trustedContext = $this->trustedContext();
        $context = app(AiExtensionRegistry::class)->context($trustedContext);

        $this->assertArrayNotHasKey('user_id', $context);
        $this->assertSame(999, $context[$provider::class]['user_id']);
    }

    public function test_invalid_context_blocks_context_and_tool_providers_before_invocation(): void
    {
        $contextCalls = (object) ['count' => 0];
        $toolCalls = (object) ['count' => 0];

        $contextProvider = new class($contextCalls) implements AiContextProvider
        {
            public function __construct(private \stdClass $calls) {}

            public function buildContext(array $trustedContext): array
            {
                $this->calls->count++;

                return ['should_not_run' => true];
            }
        };

        $toolProvider = new class($toolCalls) implements AiToolProvider
        {
            public function __construct(private \stdClass $calls) {}

            public function definitions(array $trustedContext): array
            {
                $this->calls->count++;

                return [];
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                $this->calls->count++;

                return [];
            }
        };

        $this->app->instance($contextProvider::class, $contextProvider);
        $this->app->instance($toolProvider::class, $toolProvider);
        $this->app->tag($contextProvider::class, 'lenya.ai.context-providers');
        $this->app->tag($toolProvider::class, 'lenya.ai.tool-providers');

        foreach ([
            fn () => app(AiExtensionRegistry::class)->context(['user_id' => 7]),
            fn () => app(AiExtensionRegistry::class)->toolDefinitions(['user_id' => 7]),
            fn () => app(AiExtensionRegistry::class)->preview('workspace.create_report', [], ['user_id' => 7]),
        ] as $operation) {
            try {
                $operation();
                $this->fail('A provider was accessed without a valid trusted context.');
            } catch (RuntimeUnavailableException $exception) {
                $this->assertSame('ai_context_invalid', $exception->stableCode());
            }
        }

        $this->assertSame(0, $contextCalls->count);
        $this->assertSame(0, $toolCalls->count);
    }

    public function test_extension_counts_ignore_tagged_services_that_do_not_implement_provider_contracts(): void
    {
        $this->app->instance('test.ai.invalid-context-provider', new \stdClass);
        $this->app->instance('test.ai.invalid-tool-provider', new \stdClass);
        $this->app->tag('test.ai.invalid-context-provider', 'lenya.ai.context-providers');
        $this->app->tag('test.ai.invalid-tool-provider', 'lenya.ai.tool-providers');

        $counts = app(AiExtensionRegistry::class)->counts();

        $this->assertSame(
            count(array_filter(
                $this->taggedServices('lenya.ai.context-providers'),
                static fn ($provider): bool => $provider instanceof AiContextProvider,
            )),
            $counts['context'],
        );
        $this->assertSame(
            count(array_filter(
                $this->taggedServices('lenya.ai.tool-providers'),
                static fn ($provider): bool => $provider instanceof AiToolProvider,
            )),
            $counts['tools'],
        );
    }

    /** @return array<int, mixed> */
    private function taggedServices(string $tag): array
    {
        return iterator_to_array(app()->tagged($tag), false);
    }

    private function trustedContext(string $scope = 'private'): array
    {
        $user = new User;
        $user->forceFill(['id' => 7]);

        $tenant = null;
        $workspace = null;
        $tenantId = null;
        $workspaceId = null;

        if ($scope === 'workspace') {
            $tenant = new Tenant;
            $tenant->forceFill(['id' => 5]);

            $workspace = new Workspace;
            $workspace->forceFill(['id' => 42, 'tenant_id' => 5]);

            $tenantId = 5;
            $workspaceId = 42;
        }

        $conversation = new AiConversation;
        $conversation->forceFill([
            'id' => 11,
            'user_id' => 7,
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
        ]);

        $access = \Mockery::mock(ConversationAccess::class);
        $access->shouldReceive('findFor')
            ->andReturn($conversation);
        $this->app->instance(ConversationAccess::class, $access);
        $this->app->instance(AiExtensionRegistry::class, new AiExtensionRegistry($access));

        return [
            'request_id' => '11111111-1111-4111-8111-111111111111',
            'user_id' => 7,
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'conversation_tenant_id' => $tenantId,
            'conversation_workspace_id' => $workspaceId,
            'conversation_id' => '11',
            'conversation_scope' => $scope,
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'سلام',
        ];
    }
}
