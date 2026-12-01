<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Hospitality\HospitalityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HospitalityController extends Controller
{
    public function show(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): Response {
        return Inertia::render(
            'verticals/hospitality/live/index',
            $hospitality->pageData($workspace, $branch, $request->user()),
        );
    }

    public function storeRoomType(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'capacity' => ['required', 'integer', 'min:1', 'max:300'],
            'bed_configuration' => ['nullable', 'string', 'max:180'],
            'amenities' => ['sometimes', 'array', 'max:30'],
            'amenities.*' => ['required', 'string', 'max:80'],
        ]);

        $hospitality->createRoomType($workspace, $branch, $request->user(), $data);

        return back()->with('success', 'نوع اتاق ثبت شد.');
    }

    public function storeRoom(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
            'room_number' => ['required', 'string', 'max:40'],
            'floor' => ['nullable', 'string', 'max:60'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $hospitality->createRoom($workspace, $branch, $request->user(), $data);

        return back()->with('success', 'اتاق ثبت شد.');
    }

    public function storeRate(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'nightly_rate' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'minimum_nights' => ['required', 'integer', 'min:1', 'max:365'],
            'max_occupancy' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        $hospitality->createRate($workspace, $branch, $request->user(), $data);

        return back()->with('success', 'تعرفه اتاق ثبت شد.');
    }

    public function storeReservation(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
            'rate_id' => ['required', 'integer', 'min:1'],
            'guest_name' => ['required', 'string', 'max:180'],
            'guest_email' => ['nullable', 'email', 'max:190'],
            'guest_phone' => ['nullable', 'string', 'max:40'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:300'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->createReservation($workspace, $branch, $request->user(), $data);

        return back()->with('success', 'رزرو پس از کنترل ظرفیت و تعارض زمانی تأیید شد.');
    }

    public function updateReservationDates(
        Request $request,
        int $workspace,
        int $branch,
        int $reservation,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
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
        );

        return back()->with('success', 'بازه رزرو با حفظ تعرفه و کنترل تعارض به‌روزرسانی شد.');
    }

    public function cancelReservation(
        Request $request,
        int $workspace,
        int $branch,
        int $reservation,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->cancelReservation(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['expected_revision'],
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'رزرو لغو شد و سابقه آن حفظ شد.');
    }

    public function checkIn(
        Request $request,
        int $workspace,
        int $branch,
        int $reservation,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->checkIn(
            $workspace,
            $branch,
            $reservation,
            $request->user(),
            (int) $data['expected_revision'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'پذیرش مهمان ثبت و پرونده اقامت ایجاد شد.');
    }

    public function checkOut(
        Request $request,
        int $workspace,
        int $branch,
        int $stay,
        HospitalityService $hospitality,
    ): RedirectResponse {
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

        return back()->with('success', 'خروج مهمان ثبت شد؛ اتاق تا تکمیل نظافت و بازرسی قابل رزرو نیست.');
    }

    public function addFolioItem(
        Request $request,
        int $workspace,
        int $branch,
        int $stay,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:180'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'unit_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->addFolioItem($workspace, $branch, $stay, $request->user(), $data);

        return back()->with('success', 'خدمت به پرونده مالی مهمان افزوده شد.');
    }

    public function settleFolio(
        Request $request,
        int $workspace,
        int $branch,
        int $folio,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->settleFolio(
            $workspace,
            $branch,
            $folio,
            $request->user(),
            (int) $data['financial_account_id'],
            (int) $data['category_id'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'پرونده مهمان تسویه و درآمد در دفترکل ثبت شد.');
    }

    public function storeHousekeepingTask(
        Request $request,
        int $workspace,
        int $branch,
        HospitalityService $hospitality,
    ): RedirectResponse {
        $data = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
            'task_type' => ['required', Rule::in(['cleaning', 'maintenance'])],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:4000'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $hospitality->createHousekeepingTask($workspace, $branch, $request->user(), $data);

        return back()->with('success', 'وظیفه خانه‌داری یا تعمیرات ثبت شد.');
    }

    public function transitionHousekeepingTask(
        Request $request,
        int $workspace,
        int $branch,
        int $task,
        HospitalityService $hospitality,
    ): RedirectResponse {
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

        return back()->with('success', 'وضعیت وظیفه با ثبت سابقه تغییر کرد.');
    }
}
