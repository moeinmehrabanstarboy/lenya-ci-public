<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\VandarSubscriptionBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VandarAuthorizationCallbackController extends Controller
{
    public function __invoke(
        Request $request,
        VandarSubscriptionBillingService $billing,
    ): RedirectResponse {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', 'max:40'],
            'authorization_id' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $payment = $billing->completeAuthorization(
                $data['token'],
                $data['status'],
                $data['authorization_id'] ?? null,
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('plans.index')
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('plans.index')
            ->with(
                $payment->status === 'failed' ? 'error' : 'success',
                $payment->status === 'failed'
                    ? 'مجوز برداشت بانکی تأیید نشد.'
                    : 'مجوز ثبت شد؛ تأیید اولین برداشت بانکی در حال انجام است.',
            );
    }
}
