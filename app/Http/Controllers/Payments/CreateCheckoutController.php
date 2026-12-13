<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Payments\VandarCheckoutService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CreateCheckoutController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        VandarCheckoutService $checkout,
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

        return redirect()->away(
            $checkout->create(
                $tenant,
                $plan,
                $request->user()->phone ?? null,
                $data['billing_interval'],
            )
        );
    }
}
