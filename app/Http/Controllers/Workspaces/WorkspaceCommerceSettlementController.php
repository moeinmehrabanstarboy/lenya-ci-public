<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceCommerceSettlementController extends Controller
{
    public function __construct(
        private readonly WorkspaceCommerceSettlementService $settlements,
    ) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/integrations/settlements', [
            ...$this->settlements->overview($workspace, $request->user()),
        ]);
    }

    public function show(Request $request, int $workspace, int $batch): Response
    {
        return Inertia::render('workspaces/integrations/settlement-detail', [
            ...$this->settlements->details($workspace, $batch, $request->user()),
        ]);
    }

    public function store(Request $request, int $workspace): JsonResponse
    {
        $amount = '/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/D';
        $signedAmount = '/^-?(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/D';

        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_-]{1,39}$/D'],
            'provider_account_reference' => ['nullable', 'string', 'max:120'],
            'settlement_reference' => ['required', 'string', 'max:160'],
            'payout_reference' => ['nullable', 'string', 'max:160'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/D'],
            'gross_total' => ['required', 'string', "regex:{$amount}"],
            'discount_total' => ['required', 'string', "regex:{$amount}"],
            'fee_total' => ['required', 'string', "regex:{$amount}"],
            'refund_total' => ['required', 'string', "regex:{$amount}"],
            'adjustment_total' => ['required', 'string', "regex:{$signedAmount}"],
            'net_payout' => ['required', 'string', "regex:{$signedAmount}"],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]{16,100}$/D'],
            'lines' => ['required', 'array', 'min:1', 'max:1000'],
            'lines.*' => ['required', 'array:line_type,line_reference,external_order_reference,gross_amount,discount_amount,fee_amount,refund_amount,adjustment_amount'],
            'lines.*.line_type' => ['required', 'string', 'in:sale,refund,chargeback,fee,adjustment'],
            'lines.*.line_reference' => ['nullable', 'string', 'max:160'],
            'lines.*.external_order_reference' => ['nullable', 'string', 'max:100'],
            'lines.*.gross_amount' => ['nullable', 'string', "regex:{$amount}"],
            'lines.*.discount_amount' => ['nullable', 'string', "regex:{$amount}"],
            'lines.*.fee_amount' => ['nullable', 'string', "regex:{$amount}"],
            'lines.*.refund_amount' => ['nullable', 'string', "regex:{$amount}"],
            'lines.*.adjustment_amount' => ['nullable', 'string', "regex:{$signedAmount}"],
        ]);

        $result = $this->settlements->ingest(
            $workspace,
            $request->user(),
            $validated,
        );

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function matchSaleLine(Request $request, int $workspace, int $batch, int $line): JsonResponse|RedirectResponse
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

        return $this->matchResponse($request, $matchId, 'ریزخط فروش با سفارش محلی تطبیق شد.');
    }

    public function matchCreditNoteRefundLine(Request $request, int $workspace, int $batch, int $line): JsonResponse|RedirectResponse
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

        return $this->matchResponse($request, $matchId, 'بازپرداخت اعتبارنامه با ریزخط تسویه تطبیق شد.');
    }

    public function matchRefundRecordLine(Request $request, int $workspace, int $batch, int $line): JsonResponse|RedirectResponse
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

        return $this->matchResponse($request, $matchId, 'سند بازپرداخت با ریزخط تسویه تطبیق شد.');
    }

    public function linkBankPayout(Request $request, int $workspace, int $batch): JsonResponse|RedirectResponse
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

        return $this->matchResponse($request, $matchId, 'واریز بانکی با بسته تسویه لینک شد.');
    }

    private function matchResponse(Request $request, int $matchId, string $message): JsonResponse|RedirectResponse
    {
        if ($request->headers->has('X-Inertia')) {
            return back()->with('success', $message);
        }

        return response()->json(['match_id' => $matchId, 'status' => 'matched']);
    }
}
