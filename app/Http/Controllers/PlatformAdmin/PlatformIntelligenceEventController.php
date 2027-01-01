<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PlatformIntelligenceEventController extends Controller
{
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
        'flame',
        'experience',
    ];

    public function __invoke(Request $request, RecordPlatformIntelligenceEvent $recorder): JsonResponse
    {
        $validated = $request->validate([
            'event_uuid' => ['required', 'uuid'],
            'event_name' => ['required', 'string', 'in:module.viewed,feature.used'],
            'module' => ['required', 'string', 'in:'.implode(',', self::MODULES)],
            'feature' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9._-]{0,79}$/'],
            'user_id' => ['prohibited'],
            'tenant_id' => ['prohibited'],
            'workspace_id' => ['prohibited'],
            'session_id' => ['prohibited'],
            'session_fingerprint' => ['prohibited'],
            'occurred_at' => ['prohibited'],
            'properties' => ['prohibited'],
            'page_path' => ['prohibited'],
            'url' => ['prohibited'],
            'referrer' => ['prohibited'],
        ]);

        if ($validated['event_name'] === 'feature.used' && empty($validated['feature'])) {
            throw ValidationException::withMessages([
                'feature' => 'شناسه ساختاریافته قابلیت الزامی است.',
            ]);
        }

        $tenant = app(CurrentTenant::class)->get();
        $workspace = app(CurrentWorkspace::class)->get();

        if ($workspace && (! $tenant || (int) $workspace->tenant_id !== (int) $tenant->getKey())) {
            $workspace = null;
        }

        $properties = isset($validated['feature'])
            ? ['feature_key' => $validated['feature']]
            : null;

        $accepted = $recorder->record(
            eventName: $validated['event_name'],
            userId: (int) $request->user()->getAuthIdentifier(),
            tenantId: $tenant === null ? null : (int) $tenant->getKey(),
            workspaceId: $workspace === null ? null : (int) $workspace->getKey(),
            module: $validated['module'],
            properties: $properties ?? [],
            source: 'web',
            sessionFingerprint: hash_hmac(
                'sha256',
                (string) $request->session()->getId(),
                (string) config('app.key'),
            ),
            eventUuid: strtolower($validated['event_uuid']),
        );

        return response()->json(['accepted' => $accepted], 202);
    }
}
