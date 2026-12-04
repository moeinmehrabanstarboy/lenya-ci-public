<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\VandarCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VandarPaymentCallbackController extends Controller
{
    public function __invoke(Request $request, VandarCheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'payment_status' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $payment = $checkout->complete(
                $data['token'],
                ($data['payment_status'] ?? null) === 'OK',
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('plans.index')
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('plans.index')
            ->with(
                $payment->status === 'paid' ? 'success' : 'error',
                $payment->status === 'paid'
                    ? 'پرداخت با موفقیت تأیید شد و پلن شما فعال شد.'
                    : 'پرداخت انجام نشد.',
            );
    }
}
