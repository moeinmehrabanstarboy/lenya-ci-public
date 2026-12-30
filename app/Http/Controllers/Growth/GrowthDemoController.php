<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthDemoSession;
use App\Models\Growth\GrowthIndustry;
use App\Services\Growth\GrowthDemoSandbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthDemoController extends Controller
{
    public function index(GrowthDemoSandbox $sandbox): InertiaResponse
    {
        return Inertia::render('admin/growth/demos/index', [
            'scenarios' => $sandbox->scenarios(),
            'sessions' => GrowthDemoSession::query()
                ->with('industry:id,name_fa')
                ->latest()
                ->limit(12)
                ->get()
                ->map(fn (GrowthDemoSession $session): array => [
                    'id' => $session->id,
                    'scenario' => $session->scenario_key,
                    'industry' => $session->industry?->name_fa,
                    'status' => $session->status,
                    'created_at' => $session->created_at?->toIso8601String(),
                ]),
            'result' => null,
            'notice' => session('demo_notice'),
        ]);
    }

    public function redirectGetRun(string $scenario, GrowthDemoSandbox $sandbox): RedirectResponse
    {
        abort_unless(array_key_exists($scenario, $sandbox->scenarios()), 404);
        abort_unless((bool) config('growth.demo.enabled', true), 404);

        return redirect()
            ->route('admin.growth.demos.index')
            ->with('demo_notice', 'برای اجرای سناریو، از دکمه «اجرای سناریوی نمونه» در همین صفحه استفاده کنید.');
    }

    public function run(Request $request, string $scenario, GrowthDemoSandbox $sandbox): InertiaResponse
    {
        validator(['scenario' => $scenario], [
            'scenario' => ['required', Rule::in(array_keys($sandbox->scenarios()))],
        ])->validate();

        abort_unless((bool) config('growth.demo.enabled', true), 404);

        $output = $sandbox->run($scenario);
        $industry = GrowthIndustry::query()->where('slug', $scenario)->first();

        $session = DB::transaction(function () use ($request, $scenario, $industry, $output): GrowthDemoSession {
            $session = GrowthDemoSession::query()->create([
                'session_uuid' => (string) Str::uuid(),
                'industry_id' => $industry?->id,
                'actor_id' => $request->user()->id,
                'scenario_key' => $scenario,
                'status' => 'completed',
                'input_payload' => ['source' => 'synthetic_sandbox', 'isolated' => true],
                'output_payload' => $output,
                'started_at' => now(),
                'completed_at' => now(),
            ]);

            $session->events()->create([
                'event_name' => 'sandbox.completed',
                'payload' => ['scenario' => $scenario, 'synthetic' => true],
                'occurred_at' => now(),
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'demo.sandbox_run',
                'subject_type' => GrowthDemoSession::class,
                'subject_id' => $session->id,
                'after' => ['scenario' => $scenario, 'session_uuid' => $session->session_uuid],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);

            return $session;
        });

        return Inertia::render('admin/growth/demos/index', [
            'scenarios' => $sandbox->scenarios(),
            'sessions' => GrowthDemoSession::query()
                ->with('industry:id,name_fa')
                ->latest()
                ->limit(12)
                ->get()
                ->map(fn (GrowthDemoSession $item): array => [
                    'id' => $item->id,
                    'scenario' => $item->scenario_key,
                    'industry' => $item->industry?->name_fa,
                    'status' => $item->status,
                    'created_at' => $item->created_at?->toIso8601String(),
                ]),
            'result' => [
                'id' => $session->id,
                'scenario' => $scenario,
                ...$output,
            ],
        ]);
    }
}
