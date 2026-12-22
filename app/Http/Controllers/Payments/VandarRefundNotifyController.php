<?php

namespace App\\Http\\Controllers\\Payments;

use App\\Http\\Controllers\\Controller;
use App\\Services\\Payments\\VandarRefundService;
use Illuminate\\Database\\Eloquent\\ModelNotFoundException;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Validator;
use Illuminate\\Validation\\ValidationException;

class VandarRefundNotifyController extends Controller
{
    public function __invoke(Request $request, VandarRefundService $refunds): JsonResponse
    {
        // Vandar posts form data and is not required to send an Accept header.
        // Return JSON validation errors explicitly instead of a browser redirect.
        $validator = Validator::make($request->all(), [
            'id' => ['required', 'string', 'max:255'],
            'transaction_id' => ['required', 'string', 'regex:/^[0-9]{1,32}$/'],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_number' => ['required', 'string', 'max:100'],
            'status' => ['required', 'string', 'in:DONE,FAILED'],
            'ref_code' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'received' => false,
                'message' => 'Invalid refund notification.',
            ], 422);
        }

        $data = $validator->validated();

        try {
            $payment = $refunds->reconcileNotification([
                'id' => $data['id'],
                'transaction_id' => $data['transaction_id'],
                'amount' => (int) $data['amount'],
                'payment_number' => $data['payment_number'],
                'status' => $data['status'],
                'ref_code' => $data['ref_code'] ?? null,
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'received' => false,
                'message' => 'Refund request was not found.',
            ], 404);
        } catch (ValidationException) {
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
