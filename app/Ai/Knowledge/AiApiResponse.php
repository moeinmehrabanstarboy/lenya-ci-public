<?php

namespace App\Ai\Knowledge;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class AiApiResponse
{
    public static function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => ['request_id' => self::requestId()],
            'errors' => [],
        ], $status);
    }

    /** @param array<string, mixed> $details */
    public static function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json([
            'data' => null,
            'meta' => ['request_id' => self::requestId()],
            'errors' => [$error],
        ], $status);
    }

    private static function requestId(): string
    {
        $requestId = request()->attributes->get('request_id');

        return is_string($requestId) && $requestId !== ''
            ? $requestId
            : (string) Str::uuid();
    }
}
