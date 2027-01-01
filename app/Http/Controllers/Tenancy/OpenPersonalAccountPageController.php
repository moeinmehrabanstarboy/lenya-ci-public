<?php

namespace App\Http\Controllers\Tenancy;

use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tenancy\SwitchCurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class OpenPersonalAccountPageController extends Controller
{
    public function __invoke(
        Request $request,
        string $target,
        NavigationTargetRegistry $navigation,
        SwitchCurrentTenant $switchTenant,
    ): RedirectResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $destination = $navigation->privateDestinationFor($user, $target);
        abort_unless(is_string($destination), 404);

        $tenant = $user->personalTenant()->firstOrFail();

        if ((int) $tenant->personal_owner_id !== (int) $user->getKey()) {
            abort(404);
        }

        // This is reached only through a short-lived signed route after the
        // user follows the navigation link. The existing tenant switch service
        // validates membership, clears the old workspace and records an audit event.
        $switchTenant->execute($user, (int) $tenant->getKey(), $request);

        return redirect()->route($destination);
    }
}
