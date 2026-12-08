<?php

namespace App\Ai\Actions\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ActionApiResponse
{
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
                'request_id' => (string) (
                    $request->attributes->get('ai_request_id')
                    ?? Str::uuid()
                ),
            ],
            'errors' => $errors,
        ], 422);
    }
}
