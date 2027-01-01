<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Payments\VandarDirectDebitService;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CreateVandarDirectDebitAuthorizationController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        VandarSubscriptionBillingService $billing,
        VandarDirectDebitService $directDebit,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $data = $request->validate([
            'plan' => ['required', 'string', 'exists:plans,code'],
            'bank_code' => ['required', 'string', 'max:10'],
            'mobile' => ['required', 'regex:/^09\d{9}$/'],
            'direct_debit_consent' => ['accepted'],
        ]);

        $tenant = $currentTenant->require();
        $owner = $tenant->users()
            ->where('users.id', $request->user()->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($owner, 403);

        $availableBank = collect($directDebit->activeBanks())
            ->contains(fn (array $bank): bool => ($bank['code'] ?? null) === $data['bank_code']);

        abort_unless($availableBank, 422, 'بانک انتخاب‌شده در حال حاضر برای برداشت خودکار فعال نیست.');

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
            properties: ['plan_code' => (string) $plan->code],
        );

        return redirect()->away(
            $billing->beginAuthorization(
                $tenant,
                $plan,
                $request->user(),
                $data['bank_code'],
                $data['mobile'],
                true,
                $request->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null,
                $request->userAgent() ? hash_hmac('sha256', $request->userAgent(), (string) config('app.key')) : null,
            ),
        );
    }
}
