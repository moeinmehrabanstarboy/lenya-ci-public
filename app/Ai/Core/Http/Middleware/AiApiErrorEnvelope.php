<?php

namespace App\Ai\Core\Http\Middleware;

use App\Ai\Core\Http\AiApiResponse;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AiApiErrorEnvelope
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } catch (TokenMismatchException) {
            return AiApiResponse::failure(
                $request,
                'csrf_token_mismatch',
                'نشست امنیتی منقضی یا نامعتبر است؛ صفحه را تازه‌سازی و دوباره تلاش کنید.',
                419,
            );
        } catch (AuthenticationException) {
            return AiApiResponse::failure(
                $request,
                'authentication_required',
                'برای استفاده از Lenya AI باید وارد حساب کاربری شوید.',
                401,
            );
        } catch (AuthorizationException) {
            return AiApiResponse::failure(
                $request,
                'forbidden',
                'دسترسی لازم برای این درخواست وجود ندارد.',
                403,
            );
        } catch (ModelNotFoundException) {
            return AiApiResponse::failure(
                $request,
                'resource_not_found',
                'منبع درخواستی پیدا نشد یا در دسترس نیست.',
                404,
            );
        } catch (ThrottleRequestsException) {
            return AiApiResponse::failure(
                $request,
                'rate_limited',
                'تعداد درخواست‌ها بیش از حد مجاز است؛ کمی بعد دوباره تلاش کنید.',
                429,
            );
        } catch (Throwable $exception) {
            Log::error('ai.api.unhandled_error', [
                'request_id' => $request->attributes->get('ai_request_id'),
                'exception' => $exception::class,
            ]);

            return AiApiResponse::failure(
                $request,
                'internal_error',
                'در پردازش درخواست هوش مصنوعی خطای داخلی رخ داد.',
                500,
            );
        }
    }
}
