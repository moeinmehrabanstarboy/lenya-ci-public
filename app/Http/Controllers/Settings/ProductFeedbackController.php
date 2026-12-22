<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class ProductFeedbackController extends Controller
{
    private const CATEGORIES = [
        'missing_feature',
        'ease_of_use',
        'performance',
        'reliability',
        'support',
        'billing',
        'other',
    ];

    private const MODULES = [
        'dashboard',
        'subscriptions',
        'growth',
        'personal-finance',
        'workspace',
        'projects',
        'store',
        'operations',
        'manufacturing',
        'restaurant',
        'hospitality',
        'gaming',
        'payroll',
        'reports',
        'settings',
        'members',
        'integrations',
    ];

    private const FEATURE_KEYS = [
        'workspace.personal.provision',
        'workspace.business.create',
        'workspace.branch.create',
    ];

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/feedback', [
            'status' => $request->session()->get('status'),
            'categories' => [
                ['value' => 'missing_feature', 'label' => 'قابلیت موردنیاز وجود ندارد'],
                ['value' => 'ease_of_use', 'label' => 'استفاده دشوار است'],
                ['value' => 'performance', 'label' => 'سرعت و کارایی'],
                ['value' => 'reliability', 'label' => 'پایداری و خطا'],
                ['value' => 'support', 'label' => 'نیاز به راهنمایی یا پشتیبانی'],
                ['value' => 'billing', 'label' => 'اشتراک و پرداخت'],
                ['value' => 'other', 'label' => 'سایر موارد'],
            ],
            'modules' => self::MODULES,
            'featureKeys' => self::FEATURE_KEYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'module' => ['nullable', 'string', 'in:'.implode(',', self::MODULES)],
            'feature_key' => ['nullable', 'string', 'in:'.implode(',', self::FEATURE_KEYS)],
            'message' => ['prohibited'],
            'comment' => ['prohibited'],
            'email' => ['prohibited'],
            'phone' => ['prohibited'],
            'ip_address' => ['prohibited'],
            'user_id' => ['prohibited'],
            'tenant_id' => ['prohibited'],
            'workspace_id' => ['prohibited'],
            'status' => ['prohibited'],
            'submitted_at' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
        ]);

        $tenant = app(CurrentTenant::class)->get();
        $workspace = app(CurrentWorkspace::class)->get();

        if ($workspace !== null
            && ($tenant === null || (int) $workspace->tenant_id !== (int) $tenant->getKey())) {
            $workspace = null;
        }

        $actorId = (int) $request->user()->getAuthIdentifier();
        $tenantId = $tenant === null ? null : (int) $tenant->getKey();
        $workspaceId = $workspace === null ? null : (int) $workspace->getKey();

        DB::transaction(function () use ($request, $validated, $actorId, $tenantId, $workspaceId): void {
            $actor = User::query()
                ->whereKey($actorId)
                ->lockForUpdate()
                ->first();

            if ($actor === null || $actor->disabled_at !== null) {
                throw new AuthorizationException('Only an active account can submit product feedback.');
            }

            if ($tenantId !== null) {
                $tenantMembership = DB::table('tenant_user')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $actorId)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['user_id']);

                if ($tenantMembership === null) {
                    throw new AuthorizationException('The active Tenant membership is required for scoped feedback.');
                }
            }

            if ($workspaceId !== null) {
                $workspaceExists = DB::table('workspaces')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $workspaceId)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->exists();

                $workspaceMembership = DB::table('workspace_user')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('user_id', $actorId)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['user_id']);

                if (! $workspaceExists || $workspaceMembership === null) {
                    throw new AuthorizationException('An active Workspace membership is required for scoped feedback.');
                }
            }

            $submittedAt = now();

            DB::table('platform_product_feedback')->insert([
                'user_id' => $actor->getKey(),
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'rating' => (int) $validated['rating'],
                'category' => $validated['category'],
                'module' => $validated['module'] ?? null,
                'feature_key' => $validated['feature_key'] ?? null,
                'status' => 'new',
                'submitted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ]);

            if ($validated['category'] === 'support') {
                app(RecordPlatformIntelligenceEvent::class)->record(
                    eventName: 'support.requested',
                    userId: (int) $actor->getKey(),
                    tenantId: $tenantId,
                    workspaceId: $workspaceId,
                    module: $validated['module'] ?? 'settings',
                    properties: ['support_category' => 'support'],
                );
            }
        }, 3);

        return to_route('feedback.edit')->with('status', 'feedback-submitted');
    }
}
