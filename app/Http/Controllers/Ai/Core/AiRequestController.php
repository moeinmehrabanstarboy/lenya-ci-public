<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Http\AiApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiRequestController extends Controller
{
    public function show(Request $request, string $requestId): JsonResponse
    {
        $record = AiRequest::query()
            ->whereKey($requestId)
            ->where('user_id', $request->user()->getKey())
            ->firstOrFail();

        $staleAfter = max(60, (int) config('ai.runtime.timeout', 60) + 30);

        if ($record->status === 'processing'
            && $record->started_at
            && $record->started_at->lt(now()->subSeconds($staleAfter))) {
            $record->forceFill([
                'status' => 'expired',
                'failure_code' => 'request_expired',
                'completed_at' => now(),
            ])->save();

            $record->messages()
                ->where('role', 'assistant')
                ->where('status', 'processing')
                ->update(['status' => 'expired']);
        }

        return AiApiResponse::success($request, [
            'request_id' => (string) $record->getKey(),
            'conversation_id' => $record->conversation_id,
            'status' => $record->fresh()->status,
            'failure_code' => $record->fresh()->failure_code,
            'started_at' => $record->started_at?->toISOString(),
            'completed_at' => $record->fresh()->completed_at?->toISOString(),
        ]);
    }
}
