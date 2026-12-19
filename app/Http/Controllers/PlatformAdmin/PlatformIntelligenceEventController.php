<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    ];

    public function __invoke(Request $request): JsonResponse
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

        DB::table('platform_intelligence_events')->insertOrIgnore([
            'event_uuid' => strtolower($validated['event_uuid']),
            'event_name' => $validated['event_name'],
            'user_id' => (int) $request->user()->getAuthIdentifier(),
            'tenant_id' => $tenant?->getKey(),
            'workspace_id' => $workspace?->getKey(),
            'module' => $validated['module'],
            'source' => 'web',
            'session_fingerprint' => hash_hmac(
                'sha256',
                (string) $request->session()->getId(),
                (string) config('app.key'),
            ),
            'properties' => $properties === null ? null : json_encode($properties, JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['accepted' => true], 202);
    }
}
