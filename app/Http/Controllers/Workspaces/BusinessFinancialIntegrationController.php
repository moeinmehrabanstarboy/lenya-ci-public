<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Operations\BusinessFinancialIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessFinancialIntegrationController extends Controller
{
    public function purchasePayments(
        Request $request,
        int $workspace,
        BusinessFinancialIntegrationService $integration,
    ): Response {
        return Inertia::render(
            'verticals/store/live/purchase-payments/index',
            $integration->purchasePaymentsPageData($workspace, $request->user()),
        );
    }

    public function recordPurchasePayment(
        Request $request,
        int $workspace,
        int $order,
        BusinessFinancialIntegrationService $integration,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $integration->recordPurchasePayment(
            $workspace,
            $order,
            $request->user(),
            $data,
        );

        return back()->with('success', 'پرداخت خرید از دفترکل مشترک ثبت شد.');
    }

    public function reversePurchasePayment(
        Request $request,
        int $workspace,
        int $order,
        int $payment,
        BusinessFinancialIntegrationService $integration,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $integration->reversePurchasePayment(
            $workspace,
            $order,
            $payment,
            $request->user(),
            $data,
        );

        return back()->with('success', 'برگشت پرداخت در دفترکل ثبت شد و سابقه اصلی حفظ شد.');
    }

}
