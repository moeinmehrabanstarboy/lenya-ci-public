<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

class GenericPasswordResetLinkResponse implements
    SuccessfulPasswordResetLinkRequestResponse,
    FailedPasswordResetLinkRequestResponse
{
    private const MESSAGE = 'اگر این ایمیل در لنیا ثبت شده باشد، دستورالعمل بازیابی رمز ارسال خواهد شد.';

    public function __construct(string $status)
    {
        // Fortify supplies different status values for known and unknown emails.
        // Deliberately do not expose that distinction to the requester.
    }

    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse([
                'message' => self::MESSAGE,
            ]);
        }

        return redirect()->back()->with('status', self::MESSAGE);
    }
}
