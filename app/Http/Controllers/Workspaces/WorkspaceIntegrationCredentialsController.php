<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceIntegrationCredentialsController extends Controller
{
    public function __construct(
        private readonly WorkspaceIntegrationCredentialService $credentials,
    ) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/integrations/credentials', [
            ...$this->credentials->overview($workspace, $request->user()),
        ]);
    }

    public function store(Request $request, int $workspace): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_-]{1,59}$/D'],
            'credential_key' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_.-]{1,79}$/D'],
            'password' => ['required', 'string', 'max:8192'],
        ]);

        try {
            $this->credentials->store(
                $workspace,
                $request->user(),
                $validated['provider'],
                $validated['credential_key'],
                $validated['password'],
            );
        } finally {
            // Laravel excludes fields named password from old-input flashing.
            // Also release the request reference before returning or handling errors.
            $request->replace($request->except('password'));
            unset($validated);
        }

        return back()->with('success', 'اعتبارنامه به‌صورت رمزنگاری‌شده ذخیره شد؛ مقدار آن دوباره نمایش داده نمی‌شود.');
    }

    public function revoke(Request $request, int $workspace, int $credential): RedirectResponse
    {
        $this->credentials->revoke($workspace, $credential, $request->user());

        return back()->with('success', 'اعتبارنامه لغو شد؛ سابقه آن برای Audit حفظ شده است.');
    }
}
