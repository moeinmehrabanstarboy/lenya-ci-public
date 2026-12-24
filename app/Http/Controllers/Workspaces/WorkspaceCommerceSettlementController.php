<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceCommerceSettlementController extends Controller
{
    public function __construct(
        private readonly WorkspaceCommerceSettlementService $settlements,
    ) {}

    public function store(Request $request, int $workspace): JsonResponse
    {
        $result = $this->settlements->ingest(
            $workspace,
            $request->user(),
            $request->all(),
        );

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function matchSaleLine(Request $request, int $workspace, int $batch, int $line): JsonResponse
    {
        $data = $request->validate([
            'sale_order_id' => ['required', 'integer', 'min:1'],
        ]);

        $matchId = $this->settlements->matchSaleLine(
            $workspace,
            $batch,
            $line,
            (int) $data['sale_order_id'],
            $request->user(),
        );

        return response()->json(['match_id' => $matchId, 'status' => 'matched']);
    }

    public function matchCreditNoteRefundLine(Request $request, int $workspace, int $batch, int $line): JsonResponse
    {
        $data = $request->validate([
            'credit_note_id' => ['required', 'integer', 'min:1'],
        ]);

        $matchId = $this->settlements->matchCreditNoteRefundLine(
            $workspace,
            $batch,
            $line,
            (int) $data['credit_note_id'],
            $request->user(),
        );

        return response()->json(['match_id' => $matchId, 'status' => 'matched']);
    }

    public function matchRefundRecordLine(Request $request, int $workspace, int $batch, int $line): JsonResponse
    {
        $data = $request->validate([
            'refund_record_id' => ['required', 'integer', 'min:1'],
        ]);

        $matchId = $this->settlements->matchRefundRecordLine(
            $workspace,
            $batch,
            $line,
            (int) $data['refund_record_id'],
            $request->user(),
        );

        return response()->json(['match_id' => $matchId, 'status' => 'matched']);
    }

    public function linkBankPayout(Request $request, int $workspace, int $batch): JsonResponse
    {
        $data = $request->validate([
            'bank_transaction_id' => ['required', 'integer', 'min:1'],
        ]);

        $matchId = $this->settlements->linkBankPayout(
            $workspace,
            $batch,
            (int) $data['bank_transaction_id'],
            $request->user(),
        );

        return response()->json(['match_id' => $matchId, 'status' => 'matched']);
    }
}
