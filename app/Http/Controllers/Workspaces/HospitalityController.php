<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Hospitality\HospitalityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HospitalityController extends Controller
{
    public function workspaceEntry(
        Request $request,
        int $workspace,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $branchId = $hospitality->workspaceEntryBranchId($workspace, $request->user());

        if ($branchId === null) {
            return redirect()->route('workspaces.branches.index', [
                'workspace' => $workspace,
            ]);
        }

        return redirect()->route('workspaces.hospitality.show', [
            'workspace' => $workspace,
            'branch' => $branchId,
        ]);
    }

    public function show(Request $request, int $workspace, int $branch, HospitalityService $hospitality): Response
    {
        return Inertia::render(
            'verticals/hospitality/live/index',
            $hospitality->pageData($workspace, $branch, $request->user()),
        );
    }

    public function reservationWizardPage(Request $request, int $workspace, int $branch, HospitalityService $hospitality): Response
    {
        return Inertia::render(
            'verticals/hospitality/reservations/create',
            $hospitality->reservationWizardData($workspace, $branch, $request->user()),
        );
    }

    public function reservationsPage(Request $request, int $workspace, int $branch, HospitalityService $hospitality): Response
    {
        return Inertia::render('verticals/hospitality/reservations/index', array_merge(
            $hospitality->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'reservations'],
        ));
    }

    public function folioPage(Request $request, int $workspace, int $branch, HospitalityService $hospitality): Response
    {
        return Inertia::render('verticals/hospitality/folio/index', array_merge(
            $hospitality->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'folio'],
        ));
    }

    public function housekeepingPage(Request $request, int $workspace, int $branch, HospitalityService $hospitality): Response
    {
        return Inertia::render('verticals/hospitality/housekeeping/index', array_merge(
            $hospitality->pageData($workspace, $branch, $request->user()),
            ['pageMode' => 'housekeeping'],
        ));
    }

    public function data(Request $request, int $workspace, int $branch, HospitalityService $hospitality): JsonResponse
    {
        return response()->json($hospitality->pageData($workspace, $branch, $request->user()));
    }

    public function availability(Request $request, int $workspace, int $branch, HospitalityService $hospitality): JsonResponse
    {
        $data = $request->validate([
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'guest_count' => ['sometimes', 'integer', 'min:1', 'max:300'],
            'room_type_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($hospitality->availability(
            $workspace,
            $branch,
            $request->user(),
            $data['arrival_date'],
            $data['departure_date'],
            (int) ($data['guest_count'] ?? 1),
            isset($data['room_type_id']) ? (int) $data['room_type_id'] : null,
        ));
    }

    public function availabilityCalendar(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): JsonResponse {
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        return response()->json($hospitality->calendarAvailability(
            $workspace,
            $branch,
            $request->user(),
            $data['start_date'],
            $data['end_date'],
            (int) $data['guest_count'],
        ));
    }

    public function storeRoomType(Request $request, int $workspace, int $branch, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'capacity' => ['required', 'integer', 'min:1', 'max:300'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bed_configuration' => ['nullable', 'string', 'max:180'],
            'amenities' => ['sometimes', 'array', 'max:30'],
            'amenities.*' => ['string', 'max:60'],
        ]);

        $id = $hospitality->createRoomType($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'hospitality-room-type-created')->with('created_room_type_id', $id);
    }

    public function storeRoom(Request $request, int $workspace, int $branch, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
            'room_number' => ['required', 'string', 'max:40'],
            'floor' => ['nullable', 'string', 'max:60'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $id = $hospitality->createRoom($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'hospitality-room-created')->with('created_room_id', $id);
    }

    public function storeRate(Request $request, int $workspace, int $branch, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'nightly_rate' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'minimum_nights' => ['required', 'integer', 'min:1', 'max:365'],
            'max_occupancy' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        $id = $hospitality->createRate($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'hospitality-rate-created')->with('created_rate_id', $id);
    }

    public function storeReservation(Request $request, int $workspace, int $branch, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_time' => ['nullable', 'date_format:H:i'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:300'],
            'room_id' => ['required', 'integer', 'min:1'],
            'rate_id' => ['required', 'integer', 'min:1'],
            'guest_name' => ['required', 'string', 'max:180'],
            'guest_email' => ['nullable', 'email', 'max:190'],
            'guest_phone' => ['nullable', 'string', 'max:40'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'deposit_amount' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'deposit_financial_account_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $data['tax_rate'] = (string) ($data['tax_rate'] ?? '0.0000');
        $data['deposit_amount'] = (string) ($data['deposit_amount'] ?? '0.0000');
        $id = $hospitality->createReservation($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'hospitality-reservation-created')->with('created_reservation_id', $id);
    }

    public function updateReservationDates(Request $request, int $workspace, int $branch, int $reservation, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->updateReservationDates(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['expected_revision'],
            $data['arrival_date'],
            $data['departure_date'],
            $data['idempotency_key'],
            $data['arrival_time'] ?? null,
            $data['departure_time'] ?? null,
            $data['reason'] ?? null,
        );

        return back()->with('status', 'hospitality-reservation-dates-updated');
    }

    public function cancelReservation(Request $request, int $workspace, int $branch, int $reservation, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
            'penalty_amount' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->cancelReservation(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['expected_revision'],
            $data['reason'],
            (string) ($data['penalty_amount'] ?? '0.0000'),
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-reservation-cancelled');
    }

    public function refundReservationDeposit(
        Request $request,
        int $workspace,
        int $branch,
        int $reservation,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $ledgerEntryId = $hospitality->refundReservationDeposit(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['financial_account_id'],
            $data['idempotency_key'],
        );

        return back()
            ->with('status', 'hospitality-reservation-deposit-refunded')
            ->with('deposit_refund_ledger_entry_id', $ledgerEntryId);
    }

    public function checkIn(Request $request, int $workspace, int $branch, int $reservation, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $hospitality->checkIn(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['expected_revision'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-stay-checked-in')->with('created_stay_id', $id);
    }

    public function checkOut(Request $request, int $workspace, int $branch, int $stay, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->checkOut(
            $workspace,
            $branch,
            $stay,
            $request->user(),
            (int) $data['expected_revision'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-stay-checked-out');
    }

    public function addFolioItem(Request $request, int $workspace, int $branch, int $stay, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:180'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'unit_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $data['tax_rate'] = (string) ($data['tax_rate'] ?? '0.0000');
        $id = $hospitality->addFolioItem($workspace, $branch, $stay, $request->user(), $data);

        return back()->with('status', 'hospitality-folio-item-created')->with('created_folio_item_id', $id);
    }

    public function settleFolio(Request $request, int $workspace, int $branch, int $folio, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $hospitality->settleFolio(
            $workspace,
            $branch,
            $folio,
            $request->user(),
            (int) $data['financial_account_id'],
            (string) $data['amount'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-folio-payment-recorded')->with('ledger_entry_id', $id);
    }

    public function storeHousekeepingTask(Request $request, int $workspace, int $branch, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
            'task_type' => ['required', Rule::in(['cleaning', 'maintenance'])],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $hospitality->createHousekeepingTask($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'hospitality-housekeeping-task-created')->with('created_task_id', $id);
    }

    public function assignHousekeepingTask(
        Request $request,
        int $workspace,
        int $branch,
        int $task,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'assignee_user_id' => ['present', 'nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->assignHousekeepingTask(
            $workspace,
            $branch,
            $task,
            $request->user(),
            (int) $data['expected_revision'],
            isset($data['assignee_user_id']) ? (int) $data['assignee_user_id'] : null,
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-housekeeping-task-assigned');
    }

    public function transitionHousekeepingTask(Request $request, int $workspace, int $branch, int $task, HospitalityService $hospitality): RedirectResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['in_progress', 'inspection', 'completed'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->transitionHousekeepingTask(
            $workspace,
            $branch,
            $task,
            $request->user(),
            (int) $data['expected_revision'],
            $data['next_status'],
            (string) ($data['reason'] ?? ''),
            $data['idempotency_key'],
        );

        return back()->with('status', 'hospitality-housekeeping-task-updated');
    }
}
