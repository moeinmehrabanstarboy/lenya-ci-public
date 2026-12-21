<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Gateway\RequestCancellationRegistry;
use App\Ai\Core\Http\AiApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiRequestController extends Controller
{
    public function __construct(
        private readonly RequestCancellationRegistry $cancellations,
        private readonly ConversationAccess $conversationAccess,
    ) {}

    public function show(Request $request, string $requestId): JsonResponse
    {
        $record = $this->authorizedRequest($request, $requestId);

        $staleAfter = max(60, (int) config('ai.runtime.timeout', 60) + 30);

        if ($record->status === 'processing' && $record->started_at) {
            $expired = DB::transaction(function () use ($record, $requestId, $staleAfter): bool {
                $updated = AiRequest::query()
                    ->whereKey($requestId)
                    ->where('user_id', $record->user_id)
                    ->where('status', 'processing')
                    ->where('started_at', '<', now()->subSeconds($staleAfter))
                    ->update([
                        'status' => 'expired',
                        'failure_code' => 'request_expired',
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    return false;
                }

                $record->messages()
                    ->where('role', 'assistant')
                    ->where('status', 'processing')
                    ->update(['status' => 'expired']);

                return true;
            });

            if ($expired) {
                $this->cancellations->request($requestId);
            }
        }

        $record->refresh();

        return AiApiResponse::success($request, [
            'request_id' => (string) $record->getKey(),
            'conversation_id' => $record->conversation_id,
            'status' => $record->status,
            'failure_code' => $record->failure_code,
            'cancellation_requested' => $record->status === 'processing'
                && $this->cancellations->isRequested((string) $record->getKey()),
            'started_at' => $record->started_at?->toISOString(),
            'completed_at' => $record->completed_at?->toISOString(),
        ]);
    }

    private function authorizedRequest(Request $request, string $requestId): AiRequest
    {
        $record = AiRequest::query()
            ->whereKey($requestId)
            ->where('user_id', $request->user()->getKey())
            ->firstOrFail();

        $this->conversationAccess->findFor(
            $request->user(),
            (int) $record->conversation_id,
        );

        return $record;
    }

    public function cancel(Request $request, string $requestId): JsonResponse
    {
        $state = DB::transaction(function () use ($request, $requestId): string {
            $record = AiRequest::query()
                ->whereKey($requestId)
                ->where('user_id', $request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->conversationAccess->findFor(
                $request->user(),
                (int) $record->conversation_id,
            );

            if ($record->status === 'cancelled') {
                return 'cancelled';
            }

            if ($record->status !== 'processing') {
                return $record->status;
            }

            $this->cancellations->request($requestId);

            return 'processing';
        });

        if ($state === 'cancelled') {
            return AiApiResponse::success($request, [
                'request_id' => $requestId,
                'status' => 'cancelled',
                'cancellation_requested' => false,
            ]);
        }

        if ($state !== 'processing') {
            return AiApiResponse::failure(
                $request,
                'request_not_cancellable',
                'این درخواست دیگر در حال پردازش نیست.',
                409,
            );
        }

        return AiApiResponse::success($request, [
            'request_id' => $requestId,
            'status' => 'processing',
            'cancellation_requested' => true,
        ], 202);
    }
}
