<?php
namespace App\Http\Controllers\Tenancy;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\SwitchCurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class SwitchCurrentTenantController extends Controller
{
    public function __invoke(
        Request $request,
        SwitchCurrentTenant $switchCurrentTenant
    ): RedirectResponse {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
        ]);

        $switchCurrentTenant->execute(
            $request->user(),
            (int) $validated['tenant_id'],
            $request
        );

        return back()->with('status', 'tenant-switched');
    }
}