<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\UserPreferences\UserPreferenceService;
use App\Ai\Memory\Models\AiPrivateMemory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class PrivacySettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/privacy', [
            'analyticsEnabled' => $user->intelligence_analytics_consent_at !== null,
            'consentedAt' => $user->intelligence_analytics_consent_at?->toIso8601String(),
            'retentionDays' => (int) config('intelligence.retention_days', 180),
        ]);
    }

    public function export(Request $request)
    {
        $userId = (int) $request->user()->getAuthIdentifier();
        $payload = DB::transaction(function () use ($userId): array {
            $user = User::query()
                ->whereKey($userId)
                ->whereNull('disabled_at')
                ->lockForUpdate()
                ->firstOrFail();

            $preferences = app(UserPreferenceService::class)->forUser($user);

            $privateAiMemories = AiPrivateMemory::query()
                ->where('user_id', $userId)
                ->where(function ($query): void {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->orderBy('id')
                ->get([
                    'title',
                    'content',
                    'source_type',
                    'source_title',
                    'sensitivity',
                    'consent_granted_at',
                    'expires_at',
                    'created_at',
                    'updated_at',
                ])
                ->map(static fn (AiPrivateMemory $memory): array => [
                    'title' => (string) $memory->title,
                    'content' => (string) $memory->content,
                    'source_type' => (string) $memory->source_type,
                    'source_title' => $memory->source_title,
                    'sensitivity' => (string) $memory->sensitivity,
                    'consent_granted_at' => $memory->consent_granted_at?->toIso8601String(),
                    'expires_at' => $memory->expires_at?->toIso8601String(),
                    'created_at' => $memory->created_at?->toIso8601String(),
                    'updated_at' => $memory->updated_at?->toIso8601String(),
                ])
                ->all();

            $tenantMemberships = DB::table('tenant_user as memberships')
                ->join('tenants', 'tenants.id', '=', 'memberships.tenant_id')
                ->where('memberships.user_id', $userId)
                ->orderBy('tenants.id')
                ->get([
                    'tenants.id as tenant_id',
                    'tenants.name as tenant_name',
                    'memberships.role',
                    'memberships.status',
                    'memberships.created_at as joined_at',
                    'memberships.updated_at',
                ])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $createdTenants = DB::table('tenants')
                ->where('created_by', $userId)
                ->orderBy('id')
                ->get(['id', 'name', 'created_at'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $personalTenantOwnerships = DB::table('tenants')
                ->where('personal_owner_id', $userId)
                ->orderBy('id')
                ->get(['id', 'name', 'personal_owner_id', 'created_at'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $workspaceMemberships = DB::table('workspace_user as memberships')
                ->join('workspaces', function ($join): void {
                    $join->on('workspaces.id', '=', 'memberships.workspace_id')
                        ->on('workspaces.tenant_id', '=', 'memberships.tenant_id');
                })
                ->join('tenants', 'tenants.id', '=', 'memberships.tenant_id')
                ->where('memberships.user_id', $userId)
                ->orderBy('tenants.id')
                ->orderBy('workspaces.id')
                ->get([
                    'tenants.id as tenant_id',
                    'tenants.name as tenant_name',
                    'workspaces.id as workspace_id',
                    'workspaces.name as workspace_name',
                    'workspaces.type as workspace_type',
                    'workspaces.archived_at',
                    'memberships.role',
                    'memberships.status',
                    'memberships.created_at as joined_at',
                    'memberships.updated_at',
                ])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->join('workspaces', function ($join): void {
                    $join->on('workspaces.id', '=', 'memberships.workspace_id')
                        ->on('workspaces.tenant_id', '=', 'memberships.tenant_id');
                })
                ->join('tenants', 'tenants.id', '=', 'memberships.tenant_id')
                ->where('memberships.user_id', $userId)
                ->orderBy('tenants.id')
                ->orderBy('workspaces.id')
                ->orderBy('branches.id')
                ->get([
                    'tenants.id as tenant_id',
                    'tenants.name as tenant_name',
                    'workspaces.id as workspace_id',
                    'workspaces.name as workspace_name',
                    'branches.id as branch_id',
                    'branches.name as branch_name',
                    'memberships.role',
                    'memberships.status',
                    'memberships.is_default',
                    'memberships.created_at as joined_at',
                    'memberships.updated_at',
                ])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $retentionDays = min(3650, max(1, (int) config('intelligence.retention_days', 180)));
            $analyticsConsentEnabled = $user->intelligence_analytics_consent_at !== null;
            $analyticsQuery = DB::table('platform_intelligence_events')
                ->where('user_id', $userId)
                ->where('occurred_at', '>=', now()->subDays($retentionDays));

            $analyticsEventCount = $analyticsConsentEnabled
                ? (clone $analyticsQuery)->count()
                : 0;
            $analyticsEvents = $analyticsConsentEnabled
                ? $analyticsQuery
                    ->orderBy('occurred_at')
                    ->orderBy('id')
                    ->limit(10000)
                    ->get([
                        'event_uuid',
                        'event_name',
                        'tenant_id',
                        'workspace_id',
                        'module',
                        'feature_key',
                        'source',
                        'occurred_at',
                    ])
                    ->map(static fn (object $row): array => (array) $row)
                    ->all()
                : [];

            $payload = [
                'format' => 'lenya.account-identity-export',
                'format_version' => 1,
                'generated_at' => now()->toIso8601String(),
                'scope' => [
                    'description' => 'This export contains account identity, supported account preferences, unexpired private AI memories owned by this account, Tenant/Workspace/Branch membership history, and consented structured product-analytics event metadata.',
                    'excluded' => [
                        'shared Workspace operational and financial records',
                        'audit-event metadata that may contain information about other people',
                        'private or shared AI conversation transcripts',
                        'passwords, password-reset tokens, API tokens, session identifiers and 2FA secrets or recovery codes',
                        'expired private AI memories and arbitrary private-memory metadata or internal identifiers',
                    ],
                ],
                'account' => [
                    'id' => (int) $user->getKey(),
                    'name' => (string) $user->name,
                    'email' => (string) $user->email,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'flame_avatar_figure' => $user->flame_avatar_figure,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                    'created_at' => $user->created_at?->toIso8601String(),
                    'updated_at' => $user->updated_at?->toIso8601String(),
                ],
                'preferences' => $preferences,
                'private_ai_memories' => $privateAiMemories,
                'privacy' => [
                    'analytics_consent_enabled' => $analyticsConsentEnabled,
                    'analytics_consented_at' => $user->intelligence_analytics_consent_at?->toIso8601String(),
                    'analytics_retention_days' => $retentionDays,
                ],
                'tenant_memberships' => $tenantMemberships,
                'created_tenants' => $createdTenants,
                'personal_tenant_ownerships' => $personalTenantOwnerships,
                'workspace_memberships' => $workspaceMemberships,
                'branch_memberships' => $branchMemberships,
                'usage_analytics' => [
                    'included' => $analyticsConsentEnabled,
                    'event_count' => $analyticsEventCount,
                    'exported_event_count' => count($analyticsEvents),
                    'truncated' => $analyticsEventCount > count($analyticsEvents),
                    'events' => $analyticsEvents,
                    'note' => $analyticsConsentEnabled
                        ? 'Only allowlisted event metadata is included; session fingerprints and arbitrary properties are excluded.'
                        : 'Analytics consent is off; no analytics event rows are included.',
                ],
            ];

            return $payload;
        }, 3);

        return response()->streamDownload(
            static function () use ($payload): void {
                echo json_encode(
                    $payload,
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE
                    | JSON_THROW_ON_ERROR,
                );
            },
            'lenya-account-data-'.now()->format('Y-m-d').'.json',
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'analytics_consent' => ['required', 'boolean'],
        ]);

        $userId = (int) $request->user()->getAuthIdentifier();
        $enabled = (bool) $validated['analytics_consent'];

        DB::transaction(function () use ($userId, $enabled): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot change analytics consent.');
            }

            if ($enabled) {
                $user->forceFill([
                    'intelligence_analytics_consent_at' => now(),
                ])->save();

                return;
            }

            $user->forceFill([
                'intelligence_analytics_consent_at' => null,
            ])->save();

            // Delete only product telemetry for this account.
            // Operational, financial, subscription, audit and AI conversation records remain untouched.
            DB::table('platform_intelligence_events')
                ->where('user_id', $userId)
                ->delete();
        }, 3);

        return to_route('privacy.edit');
    }
}
