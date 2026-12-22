<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Payments\VandarCheckoutService;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CreateCheckoutController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        VandarCheckoutService $checkout,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $data = $request->validate([
            'plan' => ['required', 'string', 'exists:plans,code'],
            'billing_interval' => ['required', 'string', 'in:month,year'],
        ]);

        $tenant = $currentTenant->require();
        $owner = $tenant->users()
            ->where('users.id', $request->user()->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($owner, 403);

        $plan = Plan::query()
            ->where('code', $data['plan'])
            ->where('is_active', true)
            ->where('is_published', true)
            ->firstOrFail();

        $currentSubscription = $tenant->subscription()->with('plan')->first();

        if (
            $currentSubscription?->plan
            && $entitlements->isPlanDowngrade($currentSubscription->plan, $plan)
        ) {
            throw ValidationException::withMessages([
                'plan' => 'برای تنزل پلن، از مسیر انتخاب فضاهای باقی‌مانده استفاده کنید.',
            ]);
        }

        app(RecordPlatformIntelligenceEvent::class)->record(
            eventName: 'checkout.started',
            userId: (int) $request->user()->getAuthIdentifier(),
            tenantId: (int) $tenant->getKey(),
            workspaceId: null,
            module: 'subscriptions',
            properties: [
                'plan_code' => (string) $plan->code,
                'billing_interval' => $data['billing_interval'],
            ],
        );

        return redirect()->away(
            $checkout->create(
                $tenant,
                $plan,
                $request->user(),
                $request->user()->phone ?? null,
                $data['billing_interval'],
            )
        );
    }
}
