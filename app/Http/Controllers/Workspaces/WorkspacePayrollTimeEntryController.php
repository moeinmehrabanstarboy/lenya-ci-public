<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Payroll\PayrollTimeEntryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspacePayrollTimeEntryController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        PayrollTimeEntryService $service,
    ): Response {
        return Inertia::render(
            'workspaces/payroll/time-entries/index',
            $service->pageData($workspace, $request->user()),
        );
    }

    public function store(
        Request $request,
        Workspace $workspace,
        PayrollTimeEntryService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'period_id' => ['required', 'integer', 'min:1'],
            'employee_id' => ['required', 'integer', 'min:1'],
            'entry_type' => ['required', Rule::in(['attendance', 'leave', 'absence', 'overtime'])],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'leave_type' => ['nullable', 'required_if:entry_type,leave', Rule::in(['annual', 'sick', 'unpaid', 'other'])],
            'is_paid' => ['nullable', 'required_if:entry_type,leave', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $service->create($workspace, $request->user(), $data);

        return back()->with('success', 'ورودی کارکرد در انتظار تأیید ثبت شد.');
    }

    public function approve(
        Request $request,
        Workspace $workspace,
        int $entry,
        PayrollTimeEntryService $service,
    ): RedirectResponse {
        $service->approve($workspace, $request->user(), $entry);

        return back()->with('success', 'ورودی کارکرد تأیید شد.');
    }

    public function reject(
        Request $request,
        Workspace $workspace,
        int $entry,
        PayrollTimeEntryService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $service->reject($workspace, $request->user(), $entry, $data['reason']);

        return back()->with('success', 'ورودی کارکرد با ثبت دلیل رد شد؛ امکان ارسال تلاش اصلاح‌شده وجود دارد.');
    }
}
