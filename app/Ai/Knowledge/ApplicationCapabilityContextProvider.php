<?php

namespace App\Ai\Knowledge;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\IntentAwareAiContextProvider;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ApplicationCapabilityContextProvider implements AiContextProvider, IntentAwareAiContextProvider
{
    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly AiWorkspaceAccess $access,
        private readonly NavigationTargetRegistry $navigation,
    ) {}

    public function supportsContext(string $userMessage, string $conversationScope): bool
    {
        return preg_match(
            '/what can you do|what are your capabilities|how can you help|available features|navigation|go to|open page|which pages|report|finance|financial|accounting|inventory|stock|warehouse|payroll|hotel|hospitality|restaurant|gaming|manufacturing|what is available|چه کارهایی می‌توانی|چه کاری می‌توانی|چه کمکی می‌توانی|قابلیت‌های دستیار|توانایی‌های دستیار|صفحه|صفحات|برو به|باز کن|ناوبری|منو|گزارش|مالی|حسابداری|موجودی|انبار|حقوق|دستمزد|اقامتگاه|هتل|رستوران|تولید/iu',
            $userMessage,
        ) === 1;
    }

    /**
     * Provide the page map that the current authenticated user can actually access.
     * URLs, identifiers, memberships and permission internals never enter model context.
     *
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function buildContext(array $trustedContext): array
    {
        $user = $trustedContext['user'] ?? null;
        $scope = $trustedContext['conversation_scope'] ?? null;

        if (! $user instanceof User) {
            return [];
        }

        if ($scope === 'private') {
            if (
                $this->tenantContext->id() !== null
                || $this->workspaceContext->id() !== null
                || ($trustedContext['tenant_id'] ?? null) !== null
                || ($trustedContext['workspace_id'] ?? null) !== null
                || ($trustedContext['conversation_tenant_id'] ?? null) !== null
                || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            ) {
                return [];
            }

            return $this->contextForTargets(
                'private',
                $this->navigation->forPrivateUser($user)['targets'] ?? [],
            );
        }

        if ($scope !== 'workspace') {
            return [];
        }

        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();

        if (
            ! $tenantId
            || ! $workspaceId
            || (int) ($trustedContext['tenant_id'] ?? 0) !== $tenantId
            || (int) ($trustedContext['workspace_id'] ?? 0) !== $workspaceId
            || (int) ($trustedContext['conversation_tenant_id'] ?? 0) !== $tenantId
            || (int) ($trustedContext['conversation_workspace_id'] ?? 0) !== $workspaceId
        ) {
            return [];
        }

        try {
            $workspace = $this->access->assertCanView($user);
            $result = $this->navigation->forUser($user);
        } catch (AuthorizationException) {
            return [];
        }

        if (
            (int) $workspace->tenant_id !== $tenantId
            || (int) $workspace->getKey() !== $workspaceId
            || (int) ($result['workspace_id'] ?? 0) !== $workspaceId
        ) {
            return [];
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->first(['business_type', 'currency', 'timezone']);

        $context = $this->contextForTargets('workspace', $result['targets'] ?? []);
        if ($context === []) {
            return [];
        }

        $applicationContext = $context['application_context'];
        $applicationContext['workspace'] = [
            'name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'business_type' => mb_substr((string) ($organization->business_type ?? ''), 0, 40, 'UTF-8'),
            'currency' => strtoupper(mb_substr((string) ($organization->currency ?? ''), 0, 3, 'UTF-8')),
            'timezone' => mb_substr((string) ($organization->timezone ?? ''), 0, 80, 'UTF-8'),
        ];

        return ['application_context' => $applicationContext];
    }

    /**
     * @param  array<int, mixed>  $targets
     * @return array<string, mixed>
     */
    private function contextForTargets(string $scope, array $targets): array
    {
        $pages = [];
        $domains = [];

        foreach (array_slice($targets, 0, 100) as $target) {
            if (! is_array($target)) {
                continue;
            }

            $key = $target['key'] ?? null;
            $label = $target['label'] ?? null;

            if (! is_string($key) || ! is_string($label)) {
                continue;
            }

            $pages[] = [
                'key' => mb_substr($key, 0, 100, 'UTF-8'),
                'label' => mb_substr($label, 0, 120, 'UTF-8'),
            ];

            $segments = explode('.', $key);
            $domain = $scope === 'workspace'
                ? (count($segments) > 1 ? $segments[1] : 'workspace')
                : 'personal';

            if ($domain !== '' && ! in_array($domain, $domains, true)) {
                $domains[] = $domain;
            }
        }

        if ($pages === []) {
            return [];
        }

        return [
            'application_context' => [
                'scope' => $scope,
                'available_domains' => $domains,
                'available_pages' => $pages,
                'page_count' => count($pages),
                'boundary' => 'Authorized page discovery only. A listed page does not grant record access or imply that page operations are exposed to the assistant.',
            ],
        ];
    }
}
