<?php

namespace App\Http\Controllers\UserActivity;

use App\Http\Controllers\Controller;
use App\Models\User;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class UpdateUserActivityTimezoneController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $timezone = $request->input('timezone');

        if (
            ! is_string($timezone)
            || strlen($timezone) > 64
            || ! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
        ) {
            throw ValidationException::withMessages([
                'timezone' => 'منطقه زمانی انتخاب‌شده معتبر نیست.',
            ]);
        }

        if (Schema::hasColumn('users', 'activity_timezone')) {
            $user->forceFill(['activity_timezone' => $timezone])->save();
        }

        return back(303);
    }
}
