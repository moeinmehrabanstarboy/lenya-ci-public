<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Gaming\GamingCenterService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GamingCenterController extends Controller
{
    public function workspaceEntry(
        Request $request,
        int $workspace,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $branchId = $gaming->workspaceEntryBranchId($workspace, $request->user());

        if ($branchId === null) {
            return redirect()->route('workspaces.branches.index', [
                'workspace' => $workspace,
            ]);
        }

        return redirect()->route('workspaces.gaming.show', [
            'workspace' => $workspace,
            'branch' => $branchId,
        ]);
    }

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

    public function sessionsPage(Request $request, int $workspace, int $branch, GamingCenterService $gaming): Response
    {
        return Inertia::render('verticals/gaming/sessions/index', array_merge(
            $gaming->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'sessions'],
        ));
    }

    public function stationsPage(Request $request, int $workspace, int $branch, GamingCenterService $gaming): Response
    {
        return Inertia::render('verticals/gaming/stations/index', array_merge(
            $gaming->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'stations'],
        ));
    }

    public function tariffsPage(Request $request, int $workspace, int $branch, GamingCenterService $gaming): Response
    {
        return Inertia::render('verticals/gaming/tariffs/index', array_merge(
            $gaming->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'tariffs'],
        ));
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

    public function reportsData(
        Request $request,
        int $workspace,
        int $branch,
        GamingCenterService $gaming,
    ): JsonResponse {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        if ($from->diffInDays($to) > 365) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش نمی‌تواند بیش از ۳۶۶ روز باشد.',
            ]);
        }

        return response()->json(
            $gaming->reportData($workspace, $branch, $request->user(), $data['from'], $data['to']),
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
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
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
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $gaming->createStation($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-station-created')->with('created_station_id', $id);
    }

    public function updateStation(
        Request $request,
        int $workspace,
        int $branch,
        int $station,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->updateStation(
            $workspace,
            $branch,
            $station,
            $request->user(),
            (int) $data['expected_revision'],
            $data,
        );

        return back()->with('status', 'gaming-station-updated');
    }

    public function updateTariff(
        Request $request,
        int $workspace,
        int $branch,
        int $tariff,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'rate_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'billing_unit_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'minimum_units' => ['required', 'integer', 'min:1', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->updateTariff(
            $workspace,
            $branch,
            $tariff,
            $request->user(),
            (int) $data['expected_revision'],
            $data,
        );

        return back()->with('status', 'gaming-tariff-updated');
    }

    public function updateTariffStatus(
        Request $request,
        int $workspace,
        int $branch,
        int $tariff,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->setTariffStatus(
            $workspace,
            $branch,
            $tariff,
            $request->user(),
            (int) $data['expected_revision'],
            (bool) $data['is_active'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-tariff-status-updated');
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
            'time_package_id' => ['nullable', 'integer', 'min:1'],
            'reservation_id' => ['nullable', 'integer', 'min:1'],
            'waitlist_entry_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $sessionId = $gaming->startSession(
            $workspace,
            $branch,
            $station,
            (int) $data['tariff_id'],
            $request->user(),
            $data['idempotency_key'],
            isset($data['reservation_id']) ? (int) $data['reservation_id'] : null,
            isset($data['waitlist_entry_id']) ? (int) $data['waitlist_entry_id'] : null,
            isset($data['time_package_id']) ? (int) $data['time_package_id'] : null,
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

    public function correctSessionResult(
        Request $request,
        int $workspace,
        int $branch,
        int $session,
        GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'winner_name' => ['required', 'string', 'min:1', 'max:120'],
            'loser_name' => ['required', 'string', 'min:1', 'max:120', 'different:winner_name'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $gaming->correctSessionResult(
            $workspace,
            $branch,
            $session,
            $request->user(),
            (int) $data['expected_revision'],
            $data['winner_name'],
            $data['loser_name'],
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-result-corrected');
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
            'winner_name' => ['nullable', 'string', 'max:120'],
            'loser_name' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $matchResult = isset($data['winner_name']) || isset($data['loser_name'])
            ? [
                'winner_name' => (string) ($data['winner_name'] ?? ''),
                'loser_name' => (string) ($data['loser_name'] ?? ''),
            ]
            : null;

        $gaming->endSession(
            $workspace,
            $branch,
            $session,
            $request->user(),
            (int) $data['expected_revision'],
            $data['idempotency_key'],
            $matchResult,
        );

        return back()->with('status', 'gaming-session-ended');
    }

    public function reservationsPage(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): Response {
        return Inertia::render('verticals/gaming/reservations/index',
            $gaming->reservationsData($workspace, $branch, $request->user()));
    }

    public function reservationsData(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): JsonResponse {
        return response()->json($gaming->reservationsData($workspace, $branch, $request->user()));
    }

    public function storeReservation(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:180'],
            'contact' => ['nullable', 'string', 'max:100'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'party_size' => ['required', 'integer', 'min:1', 'max:50'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'preferred_station_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $gaming->createReservation($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-reservation-created')->with('created_reservation_id', $id);
    }

    public function confirmReservation(
        Request $request, int $workspace, int $branch, int $reservation, GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'station_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $gaming->confirmReservation($workspace, $branch, $reservation, $request->user(),
            (int) $data['expected_revision'], (int) $data['station_id'], $data['idempotency_key']);

        return back()->with('status', 'gaming-reservation-confirmed');
    }

    public function transitionReservation(
        Request $request, int $workspace, int $branch, int $reservation, GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['arrived', 'cancelled', 'no_show'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $gaming->transitionReservation($workspace, $branch, $reservation, $request->user(),
            (int) $data['expected_revision'], $data['next_status'],
            (string) ($data['reason'] ?? ''), $data['idempotency_key']);

        return back()->with('status', 'gaming-reservation-status-updated');
    }

    public function waitlistPage(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): Response {
        return Inertia::render('verticals/gaming/waitlist/index',
            $gaming->waitlistData($workspace, $branch, $request->user()));
    }

    public function waitlistData(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): JsonResponse {
        return response()->json($gaming->waitlistData($workspace, $branch, $request->user()));
    }

    public function storeWaitlistEntry(
        Request $request, int $workspace, int $branch, GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:180'],
            'contact' => ['nullable', 'string', 'max:100'],
            'device_type' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]+$/'],
            'party_size' => ['required', 'integer', 'min:1', 'max:50'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $gaming->createWaitlistEntry($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-waitlist-entry-created')->with('created_waitlist_entry_id', $id);
    }

    public function transitionWaitlistEntry(
        Request $request, int $workspace, int $branch, int $entry, GamingCenterService $gaming,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['ready', 'assigned', 'cancelled'])],
            'station_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $gaming->transitionWaitlistEntry($workspace, $branch, $entry, $request->user(),
            (int) $data['expected_revision'], $data['next_status'],
            isset($data['station_id']) ? (int) $data['station_id'] : null,
            (string) ($data['reason'] ?? ''), $data['idempotency_key']);

        return back()->with('status', 'gaming-waitlist-entry-updated');
    }

    public function storeTimePackage(Request $request, int $workspace, int $branch, GamingCenterService $gaming): RedirectResponse
    {
        $data = $request->validate([
            'tariff_id' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'included_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'package_price' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $gaming->createTimePackage($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-time-package-created')->with('created_time_package_id', $id);
    }

    public function storeCatalogService(Request $request, int $workspace, int $branch, GamingCenterService $gaming): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:food,drink,accessory,rental,other'],
            'unit_name' => ['required', 'string', 'max:24'],
            'unit_price' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $gaming->createCatalogService($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'gaming-service-created')->with('created_service_id', $id);
    }

    public function addSessionService(Request $request, int $workspace, int $branch, int $session, GamingCenterService $gaming): RedirectResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $gaming->addSessionService(
            $workspace,
            $branch,
            $session,
            $request->user(),
            (int) $data['service_id'],
            (string) $data['quantity'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-service-added')->with('created_session_service_id', $id);
    }

    public function paySessionBill(Request $request, int $workspace, int $branch, int $session, int $bill, GamingCenterService $gaming): RedirectResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $gaming->paySessionBill(
            $workspace,
            $branch,
            $session,
            $bill,
            $request->user(),
            isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null,
            isset($data['category_id']) ? (int) $data['category_id'] : null,
            (string) $data['amount'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'gaming-session-payment-recorded');
    }
}
