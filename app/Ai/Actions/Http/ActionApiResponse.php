<?php

namespace App\Ai\Actions\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ActionApiResponse
{
    public static function exception(Request $request, Throwable $exception): JsonResponse
    {
        if ($exception instanceof ValidationException) {
            return self::validation($request, $exception);
        }

        if ($exception instanceof AuthenticationException) {
            return self::failure($request, 'unauthenticated', 'Authentication is required.', 401);
        }

        if ($exception instanceof AuthorizationException) {
            return self::failure($request, 'forbidden', 'You are not authorized to perform this AI operation.', 403);
        }

        if ($exception instanceof ModelNotFoundException) {
            return self::failure($request, 'not_found', 'The requested AI resource was not found.', 404);
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            [$code, $message] = match ($status) {
                401 => ['unauthenticated', 'Authentication is required.'],
                403 => ['forbidden', 'You are not authorized to perform this AI operation.'],
                404 => ['not_found', 'The requested AI resource was not found.'],
                422 => ['request_rejected', 'The request could not be processed.'],
                429 => ['rate_limited', 'Too many requests.'],
                default => ['request_failed', 'The request could not be completed.'],
            };

            return self::failure($request, $code, $message, $status);
        }

        throw $exception;
    }

    public static function validation(Request $request, ValidationException $exception): JsonResponse
    {
        $errors = [];

        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = [
                    'code' => 'validation_error',
                    'field' => (string) $field,
                    'message' => (string) $message,
                ];
            }
        }

        return response()->json([
            'data' => null,
            'meta' => [
                'request_id' => self::requestId($request),
            ],
            'errors' => $errors,
        ], 422);
    }

    private static function failure(Request $request, string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'data' => null,
            'meta' => [
                'request_id' => self::requestId($request),
            ],
            'errors' => [[
                'code' => $code,
                'message' => $message,
            ]],
        ], $status);
    }

    private static function requestId(Request $request): string
    {
        $requestId = $request->attributes->get('ai_request_id');

        if (! is_string($requestId) || trim($requestId) === '') {
            $requestId = (string) Str::uuid();
            $request->attributes->set('ai_request_id', $requestId);
        }

        return $requestId;
    }
}
