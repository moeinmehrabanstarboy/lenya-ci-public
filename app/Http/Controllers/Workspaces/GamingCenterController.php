<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Gaming\GamingCenterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GamingCenterController extends Controller
{
    public function show(
        Request $request,
        int $workspace,
        int $branch,
        GamingCenterService $gaming,
    ): Response {
        return Inertia::render(
            'verticals/gaming/live/index',
            $gaming->pageData($workspace, $branch, $request->user()),
        );
    }

    public function index(
        Request $request,
        int $workspace,
        int $branch,
        GamingCenterService $gaming,
    ): JsonResponse {
        return response()->json(
            $gaming->pageData($workspace, $branch, $request->user()),
        );
    }

    public function storeTariff(
        Request $request,
        int $workspace,
        int $branch,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'rate_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'billing_unit_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'minimum_units' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $id = $gaming->createTariff($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-tariff-created')->with('created_tariff_id', $id);
    }

    public function storeStation(
        Request $request,
        int $workspace,
        int $branch,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $id = $gaming->createStation($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-station-created')->with('created_station_id', $id);
    }

    public function updateStationStatus(
        Request $request,
        int $workspace,
        int $branch,
        int $station,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', 'in:available,needs_review,out_of_service'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->transitionStationStatus(
            $workspace,
            $branch,
            $station,
            $request->user(),
            (int) $data['expected_revision'],
            $data['next_status'],
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-station-status-updated');
    }

    public function startSession(
        Request $request,
        int $workspace,
        int $branch,
        int $station,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'tariff_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $sessionId = $gaming->startSession(
            $workspace,
            $branch,
            $station,
            (int) $data['tariff_id'],
            $request->user(),
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-started')->with('created_session_id', $sessionId);
    }

    public function settleSession(
        Request $request,
        int $workspace,
        int $branch,
        int $session,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->settleSession(
            $workspace,
            $branch,
            $session,
            $request->user(),
            (int) $data['financial_account_id'],
            (int) $data['category_id'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-settled');
    }

    public function endSession(
        Request $request,
        int $workspace,
        int $branch,
        int $session,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->endSession(
            $workspace,
            $branch,
            $session,
            $request->user(),
            (int) $data['expected_revision'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-ended');
    }
}
