<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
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

    public function store(Request $request, PlatformMissionActivityRecorder $activities): RedirectResponse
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

        $submittedAt = now();

        $feedbackId = DB::table('platform_product_feedback')->insertGetId([
            'user_id' => (int) $request->user()->getAuthIdentifier(),
            'tenant_id' => $tenant === null ? null : (int) $tenant->getKey(),
            'workspace_id' => $workspace === null ? null : (int) $workspace->getKey(),
            'rating' => (int) $validated['rating'],
            'category' => $validated['category'],
            'module' => $validated['module'] ?? null,
            'feature_key' => $validated['feature_key'] ?? null,
            'status' => 'new',
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ]);

        $activities->record($request->user(), 'feedback', (int) $feedbackId);

        if ($validated['category'] === 'support') {
            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'support.requested',
                userId: (int) $request->user()->getAuthIdentifier(),
                tenantId: $tenant === null ? null : (int) $tenant->getKey(),
                workspaceId: $workspace === null ? null : (int) $workspace->getKey(),
                module: $validated['module'] ?? 'settings',
                properties: ['support_category' => 'support'],
            );
        }

        return to_route('feedback.edit')->with('status', 'feedback-submitted');
    }
}
