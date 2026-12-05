<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Integrations\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SmsDeliveryReportController extends Controller
{
    public function __invoke(Request $request, SmsService $sms): JsonResponse
    {
        $data = $request->validate([
            'message_id' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['delivered', 'failed'])],
            'status_code' => ['nullable', 'integer', 'min:100', 'max:599'],
        ]);

        $sms->recordDeliveryReport(
            $data['message_id'],
            $data['status'] === 'delivered',
            $data['status_code'] ?? null,
        );

        return response()->json(['data' => ['accepted' => true]]);
    }
}
