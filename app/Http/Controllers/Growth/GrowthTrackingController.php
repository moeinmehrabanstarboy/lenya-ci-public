<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GrowthTrackingController extends Controller
{
    private const ALLOWED_EVENTS = [
        'page_view',
        'cta_click',
        'lead_submit',
        'demo_request',
        'trial_activation',
        'purchase',
    ];

    // Public telemetry is deliberately token-only. Free-form labels, contact
    // details, search terms, URLs and arbitrary user-entered text are not stored.
    private const ALLOWED_UTM_KEYS = ['source', 'medium', 'campaign'];

    private const ALLOWED_PROPERTY_KEYS = [
        'page_type',
        'page_key',
        'cta_key',
        'placement',
        'experiment_key',
        'variant_key',
        'scenario_key',
        'plan_code',
        'billing_interval',
        'module_key',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_uuid' => ['required', 'uuid'],
            'event_name' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_EVENTS)],
            'visitor_key' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'session_key' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'industry_id' => ['nullable', 'integer', 'exists:growth_industries,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:growth_campaigns,id'],
            'page_path' => [
                'nullable',
                'string',
                'max:500',
                'regex:/^\/(?!\/)[A-Za-z0-9\/_-]{0,498}$/D',
            ],
            'referrer' => ['nullable', 'url', 'max:2048'],
            'utm' => ['nullable', 'array:'.implode(',', self::ALLOWED_UTM_KEYS)],
            'utm.*' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[A-Za-z][A-Za-z0-9._:-]{0,99}$/D',
            ],
            'properties' => ['nullable', 'array:'.implode(',', self::ALLOWED_PROPERTY_KEYS)],
            'properties.*' => [
                'nullable',
                'string',
                'max:80',
                'regex:/^[A-Za-z][A-Za-z0-9._:-]{0,79}$/D',
            ],
        ]);

        $visitorKey = hash_hmac('sha256', $validated['visitor_key'], (string) config('app.key'));
        $sessionKey = isset($validated['session_key'])
            ? hash_hmac('sha256', $validated['session_key'], (string) config('app.key'))
            : null;
        $referrerHost = isset($validated['referrer'])
            ? parse_url($validated['referrer'], PHP_URL_HOST)
            : null;
        $properties = $validated['properties'] ?? [];

        if (strlen((string) json_encode($properties)) > (int) config('growth.tracking.max_payload_bytes', 8192)) {
            return response()->json(['message' => 'Tracking payload is too large.'], 413);
        }

        // Tracking stores pseudonymous identifiers only. Never accept contact data here.
        DB::table('growth_tracking_events')->insertOrIgnore([
            'event_uuid' => $validated['event_uuid'],
            'event_name' => $validated['event_name'],
            'visitor_key' => $visitorKey,
            'session_key' => $sessionKey,
            'industry_id' => $validated['industry_id'] ?? null,
            'campaign_id' => $validated['campaign_id'] ?? null,
            'page_path' => $validated['page_path'] ?? null,
            'referrer_host' => is_string($referrerHost) ? Str::limit($referrerHost, 190, '') : null,
            'utm' => isset($validated['utm']) ? json_encode($validated['utm'], JSON_THROW_ON_ERROR) : null,
            'properties' => $properties ? json_encode($properties, JSON_THROW_ON_ERROR) : null,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['accepted' => true], 202);
    }
}
