<?php

namespace App\Http\Controllers\Subscriptions;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DowngradeSubscriptionController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
        ChangeSubscriptionPlan $changePlan,
    ): RedirectResponse {
        $validated = $request->validate([
            'plan' => ['required', 'string', 'max:80', Rule::exists('plans', 'code')],
            // The key must be present even when the owner intentionally keeps
            // zero writable business spaces.
            'retained_workspace_ids' => ['present', 'array', 'max:1000'],
            'retained_workspace_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $tenant = $currentTenant->require();
        $subscription = $tenant->subscription()
            ->with('plan')
            ->firstOrFail();

        $targetPlan = Plan::query()
            ->where('code', $validated['plan'])
            ->where('is_active', true)
            ->where('is_published', true)
            ->firstOrFail();

        abort_unless(
            $subscription->plan !== null
                && $entitlements->isPlanDowngrade($subscription->plan, $targetPlan),
            422,
            'این مسیر فقط برای کاهش پلن است؛ ارتقا باید از طریق پرداخت تأییدشده انجام شود.',
        );

        $changePlan->execute(
            $tenant,
            (int) $targetPlan->getKey(),
            $request->user(),
            array_map('intval', $validated['retained_workspace_ids']),
        );

        return back()->with('status', 'subscription-plan-downgraded');
    }
}
