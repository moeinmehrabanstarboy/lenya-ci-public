<?php

namespace App\Ai\Core\Gateway;

use App\Ai\Core\Http\AiApiResponse;
use App\Ai\Core\Http\SseEmitter;
use App\Ai\Core\Orchestration\Orchestrator;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\Ai\PersonalFlameQuota;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ChatGateway
{
    public function __construct(
        private readonly ConversationAccess $access,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly ConversationRuntimeGate $conversationGate,
        private readonly RuntimeConcurrencyGate $concurrencyGate,
        private readonly RequestCancellationRegistry $cancellations,
        private readonly Orchestrator $orchestrator,
        private readonly PersonalFlameQuota $personalFlameQuota,
    ) {}

    public function stream(
        Request $httpRequest,
        User $user,
        AiConversation $conversation,
        string $content,
        string $clientRequestId,
        ?string $prefetchId = null,
    ): Response {
        $isWorkspaceConversation = $conversation->scope === 'workspace';
        $tenantContext = $isWorkspaceConversation ? $this->currentTenant->get() : null;
        $activeTenantId = $tenantContext ? (int) $tenantContext->getKey() : null;
        $activeWorkspace = $isWorkspaceConversation
            ? $this->access->currentWorkspaceFor($user)
            : null;
        $activeWorkspaceId = $activeWorkspace ? (int) $activeWorkspace->getKey() : null;

        $existing = $this->findExisting($user, $conversation, $clientRequestId);

        if ($existing) {
            return $this->replayIfSamePayload($httpRequest, $existing, $content);
        }

        try {
            $conversationLock = $this->conversationGate->acquire($conversation);
        } catch (Throwable $exception) {
            $this->logConcurrencyBackendFailure($httpRequest, $exception);

            return AiApiResponse::failure(
                $httpRequest,
                'capacity_backend_unavailable',
                'زیرساخت کنترل ظرفیت هوش مصنوعی موقتاً در دسترس نیست.',
                503,
            );
        }

        if (! $conversationLock) {
            return AiApiResponse::failure(
                $httpRequest,
                'conversation_busy',
                'برای این مکالمه یک پاسخ دیگر در حال تولید است؛ پس از پایان آن دوباره تلاش کنید.',
                409,
            );
        }

        try {
            $lock = $this->concurrencyGate->acquire();
        } catch (Throwable $exception) {
            $conversationLock->release();
            $this->logConcurrencyBackendFailure($httpRequest, $exception);

            return AiApiResponse::failure(
                $httpRequest,
                'capacity_backend_unavailable',
                'زیرساخت کنترل ظرفیت هوش مصنوعی موقتاً در دسترس نیست.',
                503,
            );
        }

        if (! $lock) {
            $conversationLock->release();

            return AiApiResponse::failure(
                $httpRequest,
                'capacity_exceeded',
                'ظرفیت پردازش هوش مصنوعی در حال حاضر تکمیل است؛ کمی بعد دوباره تلاش کنید.',
                429,
            );
        }

        try {
            $prepared = DB::transaction(function () use (
                $user,
                $conversation,
                $content,
                $clientRequestId,
                $activeTenantId,
            ): array {
                AiConversation::query()
                    ->whereKey($conversation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                // Re-check the active tenant/workspace membership after the conversation lock.
                $this->access->findFor($user, $conversation->getKey());

                $existingRequest = $this->findExisting($user, $conversation, $clientRequestId);

                if ($existingRequest) {
                    return ['existing' => $existingRequest];
                }

                if (! $this->personalFlameQuota->reserve(
                    $user,
                    $conversation->scope === 'workspace' ? $activeTenantId : null,
                )) {
                    return ['quota_exceeded' => true];
                }

                $request = AiRequest::query()->create([
                    'id' => (string) Str::uuid(),
                    'conversation_id' => $conversation->getKey(),
                    'user_id' => $user->getKey(),
                    'client_request_id' => $clientRequestId,
                    'status' => 'processing',
                    'started_at' => now(),
                ]);

                $userMessage = AiMessage::query()->create([
                    'conversation_id' => $conversation->getKey(),
                    'user_id' => $user->getKey(),
                    'request_id' => $request->getKey(),
                    'role' => 'user',
                    'content' => $content,
                    'status' => 'completed',
                ]);

                $assistantMessage = AiMessage::query()->create([
                    'conversation_id' => $conversation->getKey(),
                    'user_id' => $user->getKey(),
                    'request_id' => $request->getKey(),
                    'role' => 'assistant',
                    'content' => '',
                    'status' => 'processing',
                ]);

                $conversation->forceFill(['last_message_at' => now()])->save();

                return [
                    'request' => $request,
                    'user_message' => $userMessage,
                    'assistant_message' => $assistantMessage,
                ];
            });

            if (isset($prepared['existing'])) {
                $lock->release();
                $conversationLock->release();

                return $this->replayIfSamePayload(
                    $httpRequest,
                    $prepared['existing'],
                    $content,
                );
            }

            if (isset($prepared['quota_exceeded'])) {
                $lock->release();
                $conversationLock->release();

                return AiApiResponse::failure(
                    $httpRequest,
                    'personal_flame_quota_exceeded',
                    'سهمیه اولیه ۳۰ درخواست Flame فضای شخصی به پایان رسیده است. برای استفاده بیشتر، یک پلن تجاری انتخاب کنید.',
                    429,
                );
            }

            /** @var AiRequest $aiRequest */
            $aiRequest = $prepared['request'];
            /** @var AiMessage $userMessage */
            $userMessage = $prepared['user_message'];
            /** @var AiMessage $assistantMessage */
            $assistantMessage = $prepared['assistant_message'];

            return response()->stream(function () use (
                $lock,
                $conversationLock,
                $tenantContext,
                $activeWorkspace,
                $activeTenantId,
                $activeWorkspaceId,
                $aiRequest,
                $conversation,
                $user,
                $userMessage,
                $assistantMessage,
                $prefetchId,
            ): void {
                $this->currentTenant->set($tenantContext);
                $this->currentWorkspace->set($activeWorkspace);

                try {
                    $this->runStream(
                        $aiRequest,
                        $conversation,
                        $user,
                        $userMessage,
                        $assistantMessage,
                        $activeTenantId,
                        $activeWorkspaceId,
                        $prefetchId,
                    );
                } finally {
                    $this->currentWorkspace->set(null);
                    $this->currentTenant->set(null);
                    $lock->release();
                    $conversationLock->release();
                }
            }, 200, [
                'Content-Type' => 'text/event-stream; charset=UTF-8',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
                'Connection' => 'keep-alive',
                'X-Request-Id' => (string) $aiRequest->getKey(),
            ]);
        } catch (Throwable $exception) {
            $lock->release();
            $conversationLock->release();

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{public: array<string, mixed>, provenance: array<string, mixed>}|null
     */
    private function normalizeCitation(array $data): ?array
    {
        $sourceId = filter_var($data['source_id'] ?? null, FILTER_VALIDATE_INT);
        $chunkId = filter_var($data['chunk_id'] ?? null, FILTER_VALIDATE_INT);
        $title = is_string($data['source_title'] ?? null) ? trim($data['source_title']) : '';
        $excerpt = is_string($data['snippet'] ?? null) ? trim($data['snippet']) : '';
        $checksum = is_string($data['source_checksum'] ?? null) ? trim($data['source_checksum']) : '';
        $chunkReference = is_string($data['chunk_reference'] ?? null) ? trim($data['chunk_reference']) : '';
        $rawFilename = is_string($data['source_filename'] ?? null) ? trim($data['source_filename']) : '';
        $sourceFilename = $rawFilename !== ''
            ? mb_substr(basename(str_replace('\\', '/', $rawFilename)), 0, 180, 'UTF-8')
            : '';
        $trustBoundary = $data['trust_boundary'] ?? null;

        if (
            ! is_int($sourceId)
            || $sourceId < 1
            || ! is_int($chunkId)
            || $chunkId < 1
            || $title === ''
            || $excerpt === ''
            || $checksum === ''
            || $chunkReference === ''
            || $trustBoundary !== 'untrusted_source_data'
        ) {
            return null;
        }

        $citationId = hash('sha256', $sourceId.':'.$chunkId.':'.$checksum);
        $page = filter_var($data['page'] ?? null, FILTER_VALIDATE_INT);
        $public = [
            'id' => $citationId,
            'title' => mb_substr($title, 0, 180, 'UTF-8'),
            'excerpt' => mb_substr($excerpt, 0, 360, 'UTF-8'),
            'page' => is_int($page) && $page > 0 ? $page : null,
            'sourceType' => 'knowledge',
            'chunkReference' => mb_substr($chunkReference, 0, 80, 'UTF-8'),
            'sourceFilename' => $sourceFilename !== '' ? $sourceFilename : null,
            'sourceChecksum' => $checksum,
            'trustBoundary' => 'untrusted_source_data',
        ];

        return [
            'public' => $public,
            'provenance' => [
                'citation_id' => $citationId,
                'source_id' => $sourceId,
                'source_checksum' => $checksum,
                'chunk_reference' => $chunkReference,
                'chunk_id' => $chunkId,
                'trust_boundary' => 'untrusted_source_data',
            ],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $citations
     * @param  array<string, array<string, mixed>>  $provenance
     */
    private function persistCitations(AiMessage $message, array $citations, array $provenance): void
    {
        $metadata = is_array($message->metadata) ? $message->metadata : [];
        $metadata['citations'] = array_values($citations);
        $metadata['citation_provenance'] = array_values($provenance);

        $message->forceFill(['metadata' => $metadata])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int|float|string>|null
     */
    private function normalizeFlameExpression(array $data): ?array
    {
        $expression = [];

        foreach (['pleasure', 'arousal', 'dominance'] as $axis) {
            $value = $data[$axis] ?? null;

            if (
                (! is_int($value) && ! is_float($value))
                || ! is_finite((float) $value)
                || $value < -1
                || $value > 1
            ) {
                return null;
            }

            $expression[$axis] = $value;
        }

        $hold = $data['hold'] ?? null;
        if (is_int($hold) || is_float($hold)) {
            if (is_finite((float) $hold)) {
                $expression['hold'] = max(0.3, min(60, $hold));
            }
        }

        $gestures = [
            'up-nod', 'hard-nod', 'soft-nod', 'small-beat', 'eye-lead',
            'body-lift', 'reverse', 'gap', 'hold', 'take', 'shake',
            'tilt', 'look-away', 'glance', 'lean-in',
        ];
        $gesture = $data['gesture'] ?? null;
        if (is_string($gesture) && in_array($gesture, $gestures, true)) {
            $expression['gesture'] = $gesture;
        }

        return $expression;
    }

    /** @return array<string, mixed> */
    private function publicMetadata(mixed $metadata): array
    {
        $metadata = is_array($metadata) ? $metadata : [];
        unset(
            $metadata['citation_provenance'],
            $metadata['form_draft_encrypted'],
            $metadata['form_draft_owner_user_id'],
        );

        return $metadata;
    }

    private function logConcurrencyBackendFailure(Request $request, Throwable $exception): void
    {
        Log::warning('ai.concurrency.backend_unavailable', [
            'request_id' => $request->attributes->get('ai_request_id'),
            'exception' => $exception::class,
        ]);
    }

    private function runStream(
        AiRequest $request,
        AiConversation $conversation,
        User $user,
        AiMessage $userMessage,
        AiMessage $assistantMessage,
        ?int $activeTenantId,
        ?int $activeWorkspaceId,
        ?string $prefetchId = null,
    ): void {
        $requestId = (string) $request->getKey();
        $startedAt = microtime(true);
        $answer = '';
        $citations = [];
        $citationProvenance = [];
        $actionPreviews = [];

        SseEmitter::emit('message.started', [
            'request_id' => $requestId,
            'message_id' => $assistantMessage->getKey(),
            'status' => 'processing',
        ]);

        try {
            $trustedContext = [
                'request_id' => $requestId,
                'user_id' => (int) $user->getKey(),
                'tenant_id' => $conversation->scope === 'workspace'
                    ? (int) $conversation->tenant_id
                    : $activeTenantId,
                'workspace_id' => $conversation->scope === 'workspace'
                    ? (int) $conversation->workspace_id
                    : $activeWorkspaceId,
                'conversation_tenant_id' => $conversation->tenant_id ? (int) $conversation->tenant_id : null,
                'conversation_workspace_id' => $conversation->workspace_id ? (int) $conversation->workspace_id : null,
                'conversation_id' => (string) $conversation->getKey(),
                'conversation_scope' => $conversation->scope,
                'user' => $user,
                'tenant' => $this->currentTenant->get(),
                'workspace' => $this->currentWorkspace->get(),
                'user_message' => $userMessage->content,
                'prefetch_id' => $prefetchId,
            ];

            foreach ($this->orchestrator->stream($conversation, $userMessage, $trustedContext) as $chunk) {
                if (connection_aborted() || $this->cancellations->isRequested($requestId)) {
                    if ($actionPreviews !== []) {
                        $partialContent = trim($answer) !== ''
                            ? $answer."\n\nبخشی از پیش‌نمایش‌های مستقل آماده شد؛ ادامه گردش‌کار متوقف شده است."
                            : 'بخشی از پیش‌نمایش‌های مستقل آماده شد؛ ادامه گردش‌کار متوقف شده است.';
                        $this->completeAsActionPreviews($request, $assistantMessage, $partialContent, $actionPreviews, true);
                    } else {
                        $state = $this->completeAsCancelled($request, $assistantMessage, $answer);
                        $this->emitRequestFinalizationError($requestId, $state);
                    }

                    return;
                }

                if (! $chunk instanceof RuntimeChunk) {
                    throw new RuntimeUnavailableException('runtime_invalid_chunk');
                }

                if ($chunk->type === 'event') {
                    if ($chunk->eventName === 'citation') {
                        $normalized = $this->normalizeCitation($chunk->data);

                        if ($normalized !== null) {
                            $citationId = $normalized['public']['id'];

                            if (! isset($citations[$citationId])) {
                                $citations[$citationId] = $normalized['public'];
                                $citationProvenance[$citationId] = $normalized['provenance'];
                                $this->persistCitations($assistantMessage, $citations, $citationProvenance);

                                SseEmitter::emit('citation', array_merge(
                                    $normalized['public'],
                                    ['request_id' => $requestId],
                                ));
                            }
                        }

                        continue;
                    }

                    if ($chunk->eventName === 'extension.started') {
                        SseEmitter::emit('extension.started', array_merge(
                            $chunk->data,
                            ['request_id' => $requestId],
                        ));
                    }

                    if ($chunk->eventName === 'flame.expression') {
                        $expression = $this->normalizeFlameExpression($chunk->data);

                        if ($expression !== null) {
                            SseEmitter::emit(
                                'flame.expression',
                                array_merge($expression, ['request_id' => $requestId]),
                            );
                        }
                    }

                    if ($chunk->eventName === 'navigation.target_ready') {
                        $targetId = $chunk->data['target_id'] ?? null;
                        $targetLabel = $chunk->data['label'] ?? null;

                        if (is_string($targetId) && is_string($targetLabel)) {
                            $metadata = is_array($assistantMessage->metadata)
                                ? $assistantMessage->metadata
                                : [];
                            $metadata['navigation_target_id'] = $targetId;
                            $assistantMessage->forceFill(['metadata' => $metadata])->save();

                            $navigationMessage = 'صفحه «'.$targetLabel.'» در دسترس شماست. برای باز کردن آن، پیوند زیر را انتخاب کنید.';
                            $answer = trim($answer) === ''
                                ? $navigationMessage
                                : rtrim($answer)."\n\n".$navigationMessage;

                            SseEmitter::emit('navigation.target_ready', [
                                'request_id' => $requestId,
                                'target_id' => $targetId,
                            ]);
                        }
                    }

                    continue;
                }

                if ($chunk->type === 'form_draft') {
                    $formDraft = $chunk->data;
                    $title = is_string($formDraft['title'] ?? null) ? $formDraft['title'] : 'فرم';
                    $messageContent = 'پیش‌نویس «'.$title.'» آماده تکمیل است. فیلدهای ناقص را بررسی کنید؛ ثبت نهایی به تأیید جداگانه نیاز دارد.';

                    if (! $this->completeAsFormDraft(
                        $request,
                        $assistantMessage,
                        $messageContent,
                        $formDraft,
                        (int) $user->getKey(),
                    )) {
                        $state = $this->completeAsCancelled($request, $assistantMessage, $answer);
                        $this->emitRequestFinalizationError(
                            $requestId,
                            $state === 'processing' ? (string) ($request->fresh()?->status ?? 'missing') : $state,
                        );

                        return;
                    }

                    Log::info('ai.request.form_draft_ready', [
                        'request_id' => $requestId,
                        'form_key' => $formDraft['form_key'] ?? null,
                        'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    ]);

                    SseEmitter::emit('form.draft_ready', [
                        'request_id' => $requestId,
                        'message_id' => $assistantMessage->getKey(),
                        'draft' => $formDraft,
                    ]);

                    SseEmitter::emit('message.completed', [
                        'request_id' => $requestId,
                        'message' => [
                            'id' => $assistantMessage->getKey(),
                            'role' => 'assistant',
                            'content' => $messageContent,
                            'status' => 'completed',
                            'citations' => array_values($citations),
                            'metadata' => $this->publicMetadata($assistantMessage->metadata),
                        ],
                    ]);

                    return;
                }

                if ($chunk->type === 'action_preview') {
                    $actionPreview = [
                        'tool_key' => $chunk->toolKey,
                        'requires_approval' => $chunk->requiresApproval,
                        'preview' => $chunk->data,
                    ];
                    $actionPreviews[] = $actionPreview;

                    Log::info('ai.request.action_preview_ready', [
                        'request_id' => $requestId,
                        'tool_key' => $chunk->toolKey,
                        'requires_approval' => $chunk->requiresApproval,
                        'preview_count' => count($actionPreviews),
                        'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    ]);

                    SseEmitter::emit('action.preview_ready', [
                        'request_id' => $requestId,
                        'message_id' => $assistantMessage->getKey(),
                        'tool_key' => $chunk->toolKey,
                        'preview' => $chunk->data,
                        'requires_approval' => $chunk->requiresApproval,
                    ]);

                    continue;
                }

                if ($chunk->type !== 'text' || $chunk->text === '') {
                    throw new RuntimeUnavailableException('runtime_invalid_chunk');
                }

                if (mb_strlen($answer.$chunk->text, 'UTF-8') > max(1, (int) config('ai.max_response_chars', 60000))) {
                    throw new RuntimeUnavailableException('response_limit_exceeded');
                }

                $answer .= $chunk->text;

                SseEmitter::emit('message.delta', [
                    'request_id' => $requestId,
                    'message_id' => $assistantMessage->getKey(),
                    'delta' => $chunk->text,
                ]);
            }

            if ($this->cancellations->isRequested($requestId) || connection_aborted()) {
                if ($actionPreviews !== []) {
                    $partialContent = trim($answer) !== ''
                        ? $answer."\n\nبخشی از پیش‌نمایش‌های مستقل آماده شد؛ ادامه گردش‌کار متوقف شده است."
                        : 'بخشی از پیش‌نمایش‌های مستقل آماده شد؛ ادامه گردش‌کار متوقف شده است.';
                    $this->completeAsActionPreviews($request, $assistantMessage, $partialContent, $actionPreviews, true);
                } else {
                    $state = $this->completeAsCancelled($request, $assistantMessage, $answer);
                    $this->emitRequestFinalizationError($requestId, $state);
                }

                return;
            }

            if ($actionPreviews !== []) {
                $messageContent = trim($answer) !== ''
                    ? $answer
                    : 'پیش‌نمایش عملیات آماده بررسی است. هر عملیات به‌صورت جداگانه نیازمند تأیید شماست.';

                if (! $this->completeAsActionPreviews(
                    $request,
                    $assistantMessage,
                    $messageContent,
                    $actionPreviews,
                )) {
                    $state = $this->completeAsCancelled($request, $assistantMessage, $messageContent);
                    $this->emitRequestFinalizationError(
                        $requestId,
                        $state === 'processing' ? (string) ($request->fresh()?->status ?? 'missing') : $state,
                    );

                    return;
                }

                SseEmitter::emit('message.completed', [
                    'request_id' => $requestId,
                    'message' => [
                        'id' => $assistantMessage->getKey(),
                        'role' => 'assistant',
                        'content' => $messageContent,
                        'status' => 'action_preview_ready',
                        'citations' => array_values($citations),
                        'metadata' => $this->publicMetadata($assistantMessage->metadata),
                    ],
                ]);

                return;
            }

            if ($answer === '') {
                throw new RuntimeUnavailableException('empty_response');
            }

            if (! $this->completeAsSucceeded($request, $assistantMessage, $answer)) {
                $this->emitRequestFinalizationError($requestId, (string) ($request->fresh()?->status ?? 'missing'));

                return;
            }

            Log::info('ai.request.completed', [
                'request_id' => $requestId,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'input_characters' => mb_strlen($userMessage->content, 'UTF-8'),
                'output_characters' => mb_strlen($answer, 'UTF-8'),
                'runtime_driver' => (string) config('ai.runtime.driver', 'ollama'),
                'runtime_model' => (string) config('ai.runtime.model', ''),
            ]);

            SseEmitter::emit('message.completed', [
                'request_id' => $requestId,
                'message' => [
                    'id' => $assistantMessage->getKey(),
                    'role' => 'assistant',
                    'content' => $answer,
                    'status' => 'completed',
                    'citations' => array_values($citations),
                    'metadata' => $this->publicMetadata($assistantMessage->metadata),
                ],
            ]);
        } catch (RuntimeUnavailableException $exception) {
            Log::notice('ai.request.runtime_unavailable', [
                'request_id' => $requestId,
                'failure_code' => $exception->stableCode(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);

            if ($actionPreviews !== []) {
                $partialContent = trim($answer) !== ''
                    ? $answer."\n\nپیش‌نمایش‌های آماده‌شده حفظ شدند؛ ادامه گردش‌کار به‌دلیل خطای ابزار متوقف شد."
                    : 'پیش‌نمایش‌های آماده‌شده حفظ شدند؛ ادامه گردش‌کار به‌دلیل خطای ابزار متوقف شد.';
                if ($this->completeAsActionPreviews($request, $assistantMessage, $partialContent, $actionPreviews)) {
                    SseEmitter::emit('message.completed', [
                        'request_id' => $requestId,
                        'message' => [
                            'id' => $assistantMessage->getKey(),
                            'role' => 'assistant',
                            'content' => $partialContent,
                            'status' => 'action_preview_ready',
                            'citations' => array_values($citations),
                            'metadata' => $this->publicMetadata($assistantMessage->metadata),
                        ],
                    ]);
                } else {
                    $this->emitRequestFinalizationError($requestId, (string) ($request->fresh()?->status ?? 'missing'));
                }
            } elseif ($this->completeAsFailed($request, $assistantMessage, $answer, $exception->stableCode())) {
                SseEmitter::emit('error', [
                    'request_id' => $requestId,
                    'code' => $exception->stableCode(),
                    'message' => $this->safeRuntimeMessage($exception->stableCode()),
                ]);
            } else {
                $this->emitRequestFinalizationError($requestId, (string) ($request->fresh()?->status ?? 'missing'));
            }
        } catch (Throwable $exception) {
            Log::warning('ai.request.failed', [
                'request_id' => $requestId,
                'exception' => $exception::class,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);

            if ($actionPreviews !== []) {
                $partialContent = trim($answer) !== ''
                    ? $answer."\n\nپیش‌نمایش‌های آماده‌شده حفظ شدند؛ ادامه گردش‌کار به‌دلیل خطای داخلی متوقف شد."
                    : 'پیش‌نمایش‌های آماده‌شده حفظ شدند؛ ادامه گردش‌کار به‌دلیل خطای داخلی متوقف شد.';
                if ($this->completeAsActionPreviews($request, $assistantMessage, $partialContent, $actionPreviews)) {
                    SseEmitter::emit('message.completed', [
                        'request_id' => $requestId,
                        'message' => [
                            'id' => $assistantMessage->getKey(),
                            'role' => 'assistant',
                            'content' => $partialContent,
                            'status' => 'action_preview_ready',
                            'citations' => array_values($citations),
                            'metadata' => $this->publicMetadata($assistantMessage->metadata),
                        ],
                    ]);
                } else {
                    $this->emitRequestFinalizationError($requestId, (string) ($request->fresh()?->status ?? 'missing'));
                }
            } elseif ($this->completeAsFailed($request, $assistantMessage, $answer, 'generation_failed')) {
                SseEmitter::emit('error', [
                    'request_id' => $requestId,
                    'code' => 'generation_failed',
                    'message' => 'تولید پاسخ با خطا روبه‌رو شد. وضعیت درخواست برای پیگیری ذخیره شده است.',
                ]);
            } else {
                $this->emitRequestFinalizationError($requestId, (string) ($request->fresh()?->status ?? 'missing'));
            }
        } finally {
            $this->cancellations->forget($requestId);
        }
    }

    /** @param  array<string, mixed>  $formDraft */
    private function completeAsFormDraft(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $messageContent,
        array $formDraft,
        int $ownerUserId,
    ): bool {
        return DB::transaction(function () use ($request, $assistantMessage, $messageContent, $formDraft, $ownerUserId): bool {
            $lockedRequest = AiRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'processing') {
                return false;
            }

            if ($this->cancellations->isRequested((string) $request->getKey())) {
                $this->markCancelledLocked($lockedRequest, $assistantMessage, $messageContent);

                return false;
            }

            $lockedRequest->forceFill([
                'status' => 'succeeded',
                'failure_code' => null,
                'completed_at' => now(),
            ])->save();

            $metadata = is_array($assistantMessage->metadata) ? $assistantMessage->metadata : [];
            $metadata['form_draft_encrypted'] = Crypt::encrypt($formDraft);
            $metadata['form_draft_owner_user_id'] = $ownerUserId;
            unset($metadata['form_draft']);

            $assistantMessage->forceFill([
                'content' => $messageContent,
                'status' => 'completed',
                'metadata' => $metadata,
            ])->save();

            return true;
        });
    }

    /** @param list<array<string, mixed>> $actionPreviews */
    private function completeAsActionPreviews(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $messageContent,
        array $actionPreviews,
        bool $preserveOnCancellation = false,
    ): bool {
        return DB::transaction(function () use ($request, $assistantMessage, $messageContent, $actionPreviews, $preserveOnCancellation): bool {
            $lockedRequest = AiRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'processing') {
                return false;
            }

            if (! $preserveOnCancellation && $this->cancellations->isRequested((string) $request->getKey())) {
                $this->markCancelledLocked($lockedRequest, $assistantMessage, $messageContent);

                return false;
            }

            $lockedRequest->forceFill([
                'status' => 'action_preview_ready',
                'failure_code' => null,
                'completed_at' => now(),
            ])->save();

            $metadata = is_array($assistantMessage->metadata) ? $assistantMessage->metadata : [];
            $metadata['action_previews'] = array_values($actionPreviews);
            // Keep the first preview in the legacy field for older clients and replay consumers.
            $metadata['action_preview'] = $actionPreviews[0];

            $assistantMessage->forceFill([
                'content' => $messageContent,
                'status' => 'action_preview_ready',
                'metadata' => $metadata,
            ])->save();

            return true;
        });
    }

    private function completeAsSucceeded(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $answer,
    ): bool {
        return DB::transaction(function () use ($request, $assistantMessage, $answer): bool {
            $lockedRequest = AiRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'processing') {
                return false;
            }

            if ($this->cancellations->isRequested((string) $request->getKey())) {
                $this->markCancelledLocked($lockedRequest, $assistantMessage, $answer);

                return false;
            }

            $lockedRequest->forceFill([
                'status' => 'succeeded',
                'failure_code' => null,
                'completed_at' => now(),
            ])->save();

            $assistantMessage->forceFill([
                'content' => $answer,
                'status' => 'completed',
            ])->save();

            return true;
        });
    }

    private function completeAsFailed(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $partialAnswer,
        string $failureCode,
    ): bool {
        return DB::transaction(function () use ($request, $assistantMessage, $partialAnswer, $failureCode): bool {
            $lockedRequest = AiRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'processing') {
                return false;
            }

            if ($this->cancellations->isRequested((string) $request->getKey())) {
                $this->markCancelledLocked($lockedRequest, $assistantMessage, $partialAnswer);

                return false;
            }

            $lockedRequest->forceFill([
                'status' => 'failed',
                'failure_code' => $failureCode,
                'completed_at' => now(),
            ])->save();

            $assistantMessage->forceFill([
                'content' => $partialAnswer,
                'status' => 'failed',
            ])->save();

            return true;
        });
    }

    private function completeAsCancelled(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $partialAnswer,
    ): string {
        $state = DB::transaction(function () use ($request, $assistantMessage, $partialAnswer): string {
            $lockedRequest = AiRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest) {
                return 'missing';
            }

            if ($lockedRequest->status !== 'processing') {
                return (string) $lockedRequest->status;
            }

            $this->markCancelledLocked($lockedRequest, $assistantMessage, $partialAnswer);

            return 'cancelled';
        });

        if ($state === 'cancelled') {
            Log::info('ai.request.cancelled', [
                'request_id' => (string) $request->getKey(),
                'partial_output_characters' => mb_strlen($partialAnswer, 'UTF-8'),
            ]);
        }

        return $state;
    }

    private function markCancelledLocked(
        AiRequest $request,
        AiMessage $assistantMessage,
        string $partialAnswer,
    ): void {
        $request->forceFill([
            'status' => 'cancelled',
            'failure_code' => null,
            'completed_at' => now(),
        ])->save();

        $assistantMessage->forceFill([
            'content' => $partialAnswer,
            'status' => 'cancelled',
        ])->save();
    }

    private function emitRequestFinalizationError(string $requestId, string $state): void
    {
        [$code, $message] = match ($state) {
            'expired' => ['request_expired', 'زمان مجاز درخواست به پایان رسیده است.'],
            'cancelled' => ['request_cancelled', 'درخواست توسط کاربر لغو شد.'],
            'succeeded' => ['request_already_completed', 'این درخواست قبلاً تکمیل شده است.'],
            'failed' => ['request_already_failed', 'این درخواست قبلاً با خطا پایان یافته است.'],
            default => ['request_finalized', 'وضعیت درخواست پیش‌تر نهایی شده است.'],
        };

        SseEmitter::emit('error', [
            'request_id' => $requestId,
            'code' => $code,
            'message' => $message,
        ]);
    }

    private function replayIfSamePayload(
        Request $httpRequest,
        AiRequest $existing,
        string $content,
    ): Response {
        $originalContent = $existing->messages()
            ->where('role', 'user')
            ->value('content');

        if (! is_string($originalContent)
            || ! hash_equals(hash('sha256', $originalContent), hash('sha256', $content))) {
            return AiApiResponse::failure(
                $httpRequest,
                'idempotency_key_conflict',
                'شناسه درخواست قبلاً با محتوای متفاوت استفاده شده است؛ برای پیام جدید شناسه تازه بسازید.',
                409,
            );
        }

        return $this->replay($existing);
    }

    private function replay(AiRequest $request): Response
    {
        $assistantMessage = $request->messages()
            ->where('role', 'assistant')
            ->first();

        $status = in_array($request->status, ['processing'], true) ? 202 : 200;

        return response()->stream(function () use ($request, $assistantMessage): void {
            $requestId = (string) $request->getKey();

            $metadata = is_array($assistantMessage?->metadata) ? $assistantMessage->metadata : [];
            $citations = is_array($metadata['citations'] ?? null) ? array_values($metadata['citations']) : [];

            SseEmitter::emit('message.started', [
                'request_id' => $requestId,
                'message_id' => $assistantMessage?->getKey(),
                'status' => $request->status,
                'replayed' => true,
            ]);

            foreach ($citations as $citation) {
                if (is_array($citation)) {
                    SseEmitter::emit('citation', array_merge($citation, [
                        'request_id' => $requestId,
                        'replayed' => true,
                    ]));
                }
            }

            if ($request->status === 'processing') {
                SseEmitter::emit('error', [
                    'request_id' => $requestId,
                    'code' => 'request_in_progress',
                    'message' => 'این درخواست هنوز در حال پردازش است؛ پس از پایان آن دوباره تلاش کنید.',
                    'replayed' => true,
                ]);

                return;
            }

            if ($request->status === 'action_preview_ready' && $assistantMessage) {
                $actionPreviews = is_array($metadata['action_previews'] ?? null)
                    ? array_values($metadata['action_previews'])
                    : (is_array($metadata['action_preview'] ?? null) ? [$metadata['action_preview']] : []);

                foreach ($actionPreviews as $actionPreview) {
                    if (! is_array($actionPreview)) {
                        continue;
                    }

                    SseEmitter::emit('extension.started', [
                        'request_id' => $requestId,
                        'tool_key' => data_get($actionPreview, 'tool_key'),
                        'status' => 'previewing',
                        'replayed' => true,
                    ]);

                    SseEmitter::emit('action.preview_ready', [
                        'request_id' => $requestId,
                        'message_id' => $assistantMessage->getKey(),
                        'tool_key' => data_get($actionPreview, 'tool_key'),
                        'preview' => data_get($actionPreview, 'preview', []),
                        'requires_approval' => (bool) data_get($actionPreview, 'requires_approval', true),
                        'replayed' => true,
                    ]);
                }

                SseEmitter::emit('message.completed', [
                    'request_id' => $requestId,
                    'message' => [
                        'id' => $assistantMessage->getKey(),
                        'role' => 'assistant',
                        'content' => $assistantMessage->content,
                        'status' => 'action_preview_ready',
                        'citations' => $citations,
                        'metadata' => $this->publicMetadata($metadata),
                    ],
                    'replayed' => true,
                ]);

                return;
            }

            if ($request->status === 'succeeded' && $assistantMessage) {
                $formDraft = null;
                $draftOwnerId = (int) ($metadata['form_draft_owner_user_id'] ?? 0);
                $encryptedDraft = $metadata['form_draft_encrypted'] ?? null;

                if ($draftOwnerId === (int) $request->user_id && is_string($encryptedDraft)) {
                    try {
                        $decryptedDraft = Crypt::decrypt($encryptedDraft);
                        $formDraft = is_array($decryptedDraft) ? $decryptedDraft : null;
                    } catch (Throwable) {
                        $formDraft = null;
                    }
                }

                if (is_array($formDraft) && is_string($formDraft['id'] ?? null)) {
                    SseEmitter::emit('form.draft_ready', [
                        'request_id' => $requestId,
                        'message_id' => $assistantMessage->getKey(),
                        'draft' => $formDraft,
                        'replayed' => true,
                    ]);
                }

                if ($assistantMessage->content !== '') {
                    SseEmitter::emit('message.delta', [
                        'request_id' => $requestId,
                        'message_id' => $assistantMessage->getKey(),
                        'delta' => $assistantMessage->content,
                    ]);
                }

                SseEmitter::emit('message.completed', [
                    'request_id' => $requestId,
                    'message' => [
                        'id' => $assistantMessage->getKey(),
                        'role' => 'assistant',
                        'content' => $assistantMessage->content,
                        'status' => 'completed',
                        'citations' => $citations,
                        'metadata' => $this->publicMetadata($metadata),
                    ],
                    'replayed' => true,
                ]);

                return;
            }

            if (in_array($request->status, ['failed', 'cancelled', 'expired'], true)) {
                SseEmitter::emit('error', [
                    'request_id' => $requestId,
                    'code' => $request->failure_code ?? $request->status,
                    'message' => 'این درخواست قبلاً پایان یافته است؛ برای تلاش تازه شناسه درخواست جدید بسازید.',
                    'replayed' => true,
                ]);
            }
        }, $status, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'X-Request-Id' => (string) $request->getKey(),
        ]);
    }

    private function findExisting(
        User $user,
        AiConversation $conversation,
        string $clientRequestId,
    ): ?AiRequest {
        return AiRequest::query()
            ->where('conversation_id', $conversation->getKey())
            ->where('user_id', $user->getKey())
            ->where('client_request_id', $clientRequestId)
            ->first();
    }

    private function safeRuntimeMessage(string $code): string
    {
        return match ($code) {
            'runtime_not_configured' => 'هیچ موتور هوش مصنوعی مجاز و پیکربندی‌شده‌ای در دسترس نیست.',
            'runtime_router_unavailable' => 'زیرساخت انتخاب و مسیریابی مدل محلی موقتاً در دسترس نیست.',
            'runtime_endpoint_rejected' => 'نشانی Runtime محلی به میزبان مجاز اشاره نمی‌کند.',
            'response_limit_exceeded' => 'پاسخ مدل از سقف مجاز طول بیشتر شد و متوقف گردید.',
            'unknown_tool' => 'درخواست مدل برای ابزار ثبت‌نشده رد شد.',
            'ambiguous_tool' => 'ابزار درخواست‌شده مالکیت یکتایی ندارد و رد شد.',
            'tool_arguments_too_large' => 'اطلاعات ارسالی برای پیش‌نمایش از سقف مجاز بیشتر است.',
            'tool_preview_too_large' => 'خروجی پیش‌نمایش از سقف مجاز بیشتر است.',
            'tool_preview_failed' => 'ساخت پیش‌نمایش عملیات با خطا روبه‌رو شد.',
            'tool_preview_invalid' => 'خروجی پیش‌نمایش معتبر نیست.',
            'ai_context_invalid' => 'بافت دسترسی گفتگو معتبر نیست؛ دسترسی به Providerهای هوش مصنوعی مسدود شد.',
            'runtime_authentication_failed' => 'سرویس مدل محلی دسترسی این درخواست را نپذیرفت؛ تنظیمات دسترسی Ollama را بررسی کنید.',
            'runtime_request_rejected' => 'مدل محلی درخواست گفتگو را نپذیرفت؛ قالب پیام یا ابزارها با این مدل سازگار نیستند.',
            'runtime_unavailable' => 'هیچ موتور هوش مصنوعی در حال حاضر پاسخ‌گو نیست.',
            'runtime_model_unavailable' => 'مدل انتخاب‌شده در سرویس هوش مصنوعی در دسترس نیست.',
            'runtime_stream_interrupted' => 'ارتباط با موتور محلی هنگام تولید پاسخ قطع شد.',
            'api_provider_auth_failed' => 'احراز هویت ارائه‌دهندگان رایگان هوش مصنوعی ناموفق بود.',
            'api_provider_model_unavailable' => 'مدل رایگان در ارائه‌دهنده فعلی موجود نیست.',
            'api_provider_unavailable', 'api_provider_connection_failed' => 'سهمیه یا ارتباط ارائه‌دهنده فعلی در دسترس نیست.',
            'api_provider_stream_interrupted' => 'ارتباط با ارائه‌دهنده هوش مصنوعی هنگام تولید پاسخ قطع شد.',
            'api_provider_invalid_stream', 'api_provider_invalid_tool_call', 'api_provider_invalid_tool_response' => 'پاسخ ارائه‌دهنده هوش مصنوعی قالب معتبر ندارد.',
            'api_provider_rejected_request' => 'ارائه‌دهنده فعلی درخواست یا ابزارهای ارسالی را پشتیبانی نمی‌کند.',
            'api_provider_empty_response', 'api_provider_generation_failed', 'api_provider_failed' => 'ارائه‌دهنده فعلی پاسخ معتبری تولید نکرد.',
            default => 'موتور هوش مصنوعی نتوانست پاسخ معتبری تولید کند.',
        };
    }
}
