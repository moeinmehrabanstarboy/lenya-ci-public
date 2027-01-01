<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Integrations\SmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class SmsController extends Controller
{
    public function __construct(private readonly SmsService $sms) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/sms/index', $this->sms->dashboard($workspace, $request->user()));
    }

    public function settings(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'sender_id' => ['nullable', 'string', 'max:40'],
            'enabled' => ['required', 'boolean'],
            'transactional_enabled' => ['required', 'boolean'],
            'marketing_enabled' => ['required', 'boolean'],
            'daily_message_limit' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $this->sms->updateSettings($workspace, $request->user(), $data);

        return back()->with('success', 'تنظیمات پیامک ذخیره شد.');
    }

    public function storeTemplate(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['transactional', 'marketing'])],
            'event_key' => ['nullable', 'string', 'max:80', Rule::in(SmsService::EVENT_KEYS)],
            'body' => ['required', 'string', 'min:3', 'max:4000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->sms->storeTemplate($workspace, $request->user(), $data);

        return back()->with('success', 'قالب پیامک ایجاد شد.');
    }

    public function updateTemplate(Request $request, int $workspace, int $template): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['transactional', 'marketing'])],
            'event_key' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'body' => ['required', 'string', 'min:3', 'max:4000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->sms->updateTemplate($workspace, $template, $request->user(), $data);

        return back()->with('success', 'قالب پیامک به‌روزرسانی شد.');
    }

    public function setTemplateStatus(Request $request, int $workspace, int $template): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $this->sms->setTemplateStatus(
            $workspace,
            $template,
            $request->user(),
            (bool) $data['is_active'],
        );

        return back()->with(
            'success',
            $data['is_active'] ? 'قالب پیامک فعال شد.' : 'قالب پیامک غیرفعال شد.',
        );
    }

    public function consent(Request $request, int $workspace, int $party): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(['transactional', 'marketing'])],
            'status' => ['required', Rule::in(['granted', 'revoked'])],
        ]);

        $this->sms->recordConsent($workspace, $party, $request->user(), $data['category'], $data['status']);

        return back()->with('success', $data['status'] === 'granted' ? 'رضایت ارسال ثبت شد.' : 'لغو دریافت پیامک ثبت شد.');
    }

    public function resolveUnknownOutcome(Request $request, int $workspace, int $message): RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['sent', 'delivered', 'failed'])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'provider_message_id' => ['nullable', 'string', 'max:120'],
        ]);

        $this->sms->resolveUnknownOutcome(
            $workspace,
            $message,
            $request->user(),
            $data['resolution'],
            $data['reason'],
            $data['provider_message_id'] ?? null,
        );

        return back()->with('success', 'نتیجه بررسی‌شده پیامک ثبت شد؛ هیچ ارسال تازه‌ای انجام نشد.');
    }

    public function send(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'party_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', Rule::in(['transactional', 'marketing'])],
            'body' => ['required', 'string', 'min:3', 'max:4000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $this->sms->queueMessage($workspace, (int) $data['party_id'], $request->user(), $data['category'], $data['body'], $data['idempotency_key']);

        return back()->with('success', 'پیامک در صف ارسال قرار گرفت. شناسه: '.$id);
    }

    public function sendBulk(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'party_ids' => ['required', 'array', 'min:1', 'max:100'],
            'party_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'category' => ['required', Rule::in(['transactional', 'marketing'])],
            'body' => ['required', 'string', 'min:3', 'max:4000'],
            'batch_key' => ['required', 'string', 'min:16', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $result = $this->sms->sendBulk($workspace, $request->user(), $data['party_ids'], $data['body'], $data['category'], $data['batch_key']);

        $message = 'تعداد '.count($result['queued']).' پیامک در صف قرار گرفت.';
        if ($result['skipped'] !== []) {
            $message .= ' '.count($result['skipped']).' مخاطب به دلیل نداشتن رضایت یا معتبرنبودن شماره ارسال نشدند.';
        }

        return back()->with('success', $message);
    }
}
