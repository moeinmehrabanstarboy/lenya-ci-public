<?php

namespace App\\Http\\Controllers\\Payments;

use App\\Http\\Controllers\\Controller;
use App\\Services\\Payments\\VandarRefundService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\ValidationException;

class VandarRefundNotifyController extends Controller
{
    public function __invoke(Request $request, VandarRefundService $refunds): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:255'],
            'transaction_id' => ['required', 'string', 'regex:/^[0-9]{1,32}$/'],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_number' => ['required', 'string', 'max:100'],
            'status' => ['required', 'string', 'in:DONE,FAILED'],
            'ref_code' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $payment = $refunds->reconcileNotification([
                'id' => $data['id'],
                'transaction_id' => $data['transaction_id'],
                'amount' => (int) $data['amount'],
                'payment_number' => $data['payment_number'],
                'status' => $data['status'],
                'ref_code' => $data['ref_code'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'received' => false,
                'message' => 'Refund reconciliation failed.',
            ], 422);
        }

        return response()->json([
            'received' => true,
            'payment_status' => $payment->status,
        ]);
    }
}
