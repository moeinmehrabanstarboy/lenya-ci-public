<?php

namespace App\Http\Controllers\Subscriptions;

use App\Http\Controllers\Controller;
use App\Services\Subscriptions\ManageSubscriptionCancellation;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SubscriptionCancellationController extends Controller
{
    public function schedule(
        Request $request,
        CurrentTenant $currentTenant,
        ManageSubscriptionCancellation $cancellations,
    ): RedirectResponse {
        $cancellations->schedule(
            $currentTenant->require(),
            $request->user(),
        );

        return back()->with('status', 'subscription-cancellation-scheduled');
    }

    public function resume(
        Request $request,
        CurrentTenant $currentTenant,
        ManageSubscriptionCancellation $cancellations,
    ): RedirectResponse {
        $cancellations->resume(
            $currentTenant->require(),
            $request->user(),
        );

        return back()->with('status', 'subscription-cancellation-resumed');
    }
}
