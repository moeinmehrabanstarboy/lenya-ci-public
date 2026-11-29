<?php

namespace App\Http\Controllers\Tenancy;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tenancy\SwitchCurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchCurrentTenantController extends Controller
{
    public function __invoke(
        Request $request,
        SwitchCurrentTenant $switchCurrentTenant
    ): RedirectResponse {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $switchCurrentTenant->execute(
            $user,
            (int) $validated['tenant_id'],
            $request
        );

        return back()->with('status', 'tenant-switched');
    }
}