<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Integrations\WebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WebhookController extends Controller
{
    public function __construct(private readonly WebhookService $webhooks) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/webhooks/index', [
            ...$this->webhooks->dashboard($workspace, $request->user()),
            'createdSecret' => $request->session()->pull('webhook_secret'),
            'flash' => ['success' => $request->session()->get('success')],
        ]);
    }

    public function store(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:500', 'url'],
            'events' => ['required', 'array', 'min:1', 'max:10'],
            'events.*' => ['required', 'string', Rule::in(WebhookService::EVENTS)],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:6'],
            'timeout_seconds' => ['required', 'integer', 'min:3', 'max:30'],
        ]);

        $created = $this->webhooks->createEndpoint($workspace, $request->user(), $data);

        return back()
            ->with('webhook_secret', $created['secret'])
            ->with('success', 'Webhook ساخته شد. Secret فقط یک‌بار نمایش داده می‌شود.');
    }

    public function activate(Request $request, int $workspace, int $endpoint): RedirectResponse
    {
        $this->webhooks->enableEndpoint($workspace, $endpoint, $request->user());

        return back()->with('success', 'Endpoint پس از بررسی دوباره مقصد فعال شد.');
    }

    public function rotateSecret(Request $request, int $workspace, int $endpoint): RedirectResponse
    {
        $rotated = $this->webhooks->rotateSigningSecret($workspace, $endpoint, $request->user());

        return back()
            ->with('webhook_secret', $rotated['secret'])
            ->with('success', 'Secret جدید صادر شد؛ مقدار قبلی دیگر برای امضای تحویل‌های بعدی معتبر نیست.');
    }

    public function destroy(Request $request, int $workspace, int $endpoint): RedirectResponse
    {
        $this->webhooks->disableEndpoint($workspace, $endpoint, $request->user());

        return back()->with('success', 'Endpoint غیرفعال شد؛ تاریخچه تحویل‌ها حفظ شده است.');
    }

    public function retry(Request $request, int $workspace, int $delivery): RedirectResponse
    {
        $this->webhooks->retry($workspace, $delivery, $request->user());

        return back()->with('success', 'تحویل ناموفق مجدداً در صف قرار گرفت.');
    }
}
