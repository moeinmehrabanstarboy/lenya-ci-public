<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Integrations\ApiTokenService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class ApiTokenController extends Controller
{
    public function __construct(
        private readonly ApiTokenService $tokens,
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
    ) {}

    public function index(Request $request, int $workspace): Response
    {
        $tenant = $this->currentTenant->require();
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace)
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->value('role');

        $canManage = $role !== null
            && $this->permissions->allows((string) $role, 'operations.manage', $workspace, (int) $tenant->getKey());
        $createdToken = $canManage
            ? $request->session()->pull('api_token_secret')
            : null;

        if (! $canManage) {
            $request->session()->forget('api_token_secret');
        }

        return Inertia::render('workspaces/api-tokens/index', [
            'workspace' => ['id' => $workspace],
            'canManage' => $canManage,
            'tokens' => $this->tokens->index($workspace, $request->user()),
            'availableScopes' => ApiTokenService::SCOPES,
            'createdToken' => $createdToken,
        ]);
    }

    public function store(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1', 'max:20'],
            'scopes.*' => ['required', 'string', Rule::in(ApiTokenService::SCOPES)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $created = $this->tokens->create(
            $workspace,
            $request->user(),
            $data['name'],
            $data['scopes'],
            $data['expires_at'] ?? null,
        );

        return back()->with('api_token_secret', $created['token'])->with('success', 'توکن ساخته شد؛ مقدار آن فقط یک بار نمایش داده می‌شود.');
    }

    public function destroy(Request $request, int $workspace, int $token): RedirectResponse
    {
        $this->tokens->revoke($workspace, $token, $request->user());

        return back()->with('success', 'توکن لغو شد.');
    }
}
