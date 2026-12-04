<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Payments\StripeCheckoutService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CreateCheckoutController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        StripeCheckoutService $checkout,
    ): RedirectResponse {
        $data = $request->validate([
            'plan' => ['required', 'string', 'exists:plans,code'],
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
            ->firstOrFail();

        return redirect()->away(
            $checkout->create($tenant, $plan, (string) $request->user()->email)
        );
    }
}
