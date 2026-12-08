<?php

namespace App\Ai\Core\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AiApiResponse
{
    /** @param array<string, mixed> $data
     *  @param array<string, mixed> $meta
     */
    public static function success(
        Request $request,
        array $data,
        int $status = 200,
        array $meta = [],
    ): JsonResponse {
        return response()->json([
            'data' => $data,
            'meta' => array_merge([
                'request_id' => $request->attributes->get('ai_request_id') ?? (string) Str::uuid(),
            ], $meta),
            'errors' => [],
        ], $status);
    }

    /** @param array<string, mixed> $details
     */
    public static function failure(
        Request $request,
        string $code,
        string $message,
        int $status,
        array $details = [],
    ): JsonResponse {
        return response()->json([
            'data' => null,
            'meta' => [
                'request_id' => $request->attributes->get('ai_request_id') ?? (string) Str::uuid(),
            ],
            'errors' => [[
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ]],
        ], $status);
    }
}
