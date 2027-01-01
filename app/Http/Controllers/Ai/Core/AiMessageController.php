<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Gateway\ChatGateway;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Http\AiApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class AiMessageController extends Controller
{
    public function __construct(
        private readonly ConversationAccess $access,
        private readonly ChatGateway $gateway,
    ) {}

    public function store(Request $request, int $conversation): Response
    {
        if (! $request->exists('content')) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'متن پیام و شناسه یکتای درخواست الزامی و معتبر هستند.',
                422,
            );
        }

        $validator = Validator::make($request->all(), [
            'content' => [
                'sometimes',
                'nullable',
                'string',
                'max:'.max(1, (int) config('ai.max_message_chars', 12000)),
            ],
            'client_request_id' => ['required', 'string', 'uuid', 'max:36'],
            'prefetch_id' => ['sometimes', 'nullable', 'string', 'uuid', 'max:36'],
        ]);

        if ($validator->fails()) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'متن پیام و شناسه یکتای درخواست الزامی و معتبر هستند.',
                422,
            );
        }

        try {
            $record = $this->access->findFor($request->user(), $conversation);
        } catch (ModelNotFoundException) {
            return AiApiResponse::failure(
                $request,
                'resource_not_found',
                'منبع درخواستی پیدا نشد یا در دسترس نیست.',
                404,
            );
        }

        $validated = $validator->validated();
        $content = trim((string) ($validated['content'] ?? ''));

        if ($content === '') {
            return AiApiResponse::failure(
                $request,
                'message_empty',
                'متن پیام نمی‌تواند خالی باشد.',
                422,
            );
        }

        return $this->gateway->stream(
            $request,
            $request->user(),
            $record,
            $content,
            $validated['client_request_id'],
            $validated['prefetch_id'] ?? null,
        );
    }
}
