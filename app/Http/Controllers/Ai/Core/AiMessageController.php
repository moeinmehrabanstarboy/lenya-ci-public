<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Gateway\ChatGateway;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Http\AiApiResponse;
use App\Http\Controllers\Controller;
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
        $validator = Validator::make($request->all(), [
            'content' => [
                'required',
                'string',
                'min:1',
                'max:'.max(1, (int) config('ai.max_message_chars', 12000)),
            ],
            'client_request_id' => ['required', 'string', 'uuid', 'max:36'],
        ]);

        if ($validator->fails()) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'متن پیام و شناسه یکتای درخواست الزامی و معتبر هستند.',
                422,
                ['fields' => $validator->errors()->toArray()],
            );
        }

        $record = $this->access->findFor($request->user(), $conversation);
        $validated = $validator->validated();

        return $this->gateway->stream(
            $request,
            $request->user(),
            $record,
            $validated['content'],
            $validated['client_request_id'],
        );
    }
}
