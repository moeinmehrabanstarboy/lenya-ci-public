<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifySmsDeliveryReportSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.sms.delivery_secret');
        $timestamp = (string) $request->header('X-Sms-Timestamp', '');
        $signature = (string) $request->header('X-Sms-Signature', '');

        if ($secret === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300 || ! preg_match('/^[a-f0-9]{64}$/i', $signature)) {
            return new JsonResponse(['error' => ['code' => 'invalid_signature', 'message' => 'امضای گزارش تحویل معتبر نیست.']], 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals($expected, strtolower($signature))) {
            return new JsonResponse(['error' => ['code' => 'invalid_signature', 'message' => 'امضای گزارش تحویل معتبر نیست.']], 401);
        }

        return $next($request);
    }
}
