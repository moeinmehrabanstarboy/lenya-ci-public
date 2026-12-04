<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\VandarSubscriptionBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VandarWithdrawalNotifyController extends Controller
{
    public function __invoke(
        Request $request,
        VandarSubscriptionBillingService $billing,
    ): JsonResponse {
        $data = $request->validate([
            'withdrawal_id' => ['required', 'string', 'max:255'],
            'authorization_id' => ['required', 'string', 'max:255'],
        ]);

        try {
            $payment = $billing->reconcileWithdrawal(
                $data['withdrawal_id'],
                $data['authorization_id'],
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'received' => false,
                'message' => 'Withdrawal reconciliation failed.',
            ], 422);
        }

        return response()->json([
            'received' => true,
            'payment_status' => $payment->status,
        ]);
    }
}
