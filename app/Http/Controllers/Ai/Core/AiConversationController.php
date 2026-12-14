<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Gateway\ConversationRuntimeGate;
use App\Ai\Core\Http\AiApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class AiConversationController extends Controller
{
    public function __construct(
        private readonly ConversationAccess $access,
        private readonly ConversationRuntimeGate $conversationGate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'عبارت جست‌وجو معتبر نیست.',
                422,
            );
        }

        $search = trim((string) ($validator->validated()['search'] ?? ''));
        $query = $this->access->queryFor($request->user());

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        $page = $query
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(25);

        return AiApiResponse::success($request, [
            'items' => collect($page->items())->map(fn (AiConversation $conversation): array => $this->present($conversation))->all(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'scope' => ['sometimes', 'string', 'in:private,workspace'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        if ($validator->fails()) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'اطلاعات ارسالی معتبر نیست.',
                422,
            );
        }

        $scope = $validator->validated()['scope'] ?? 'private';
        $workspace = $scope === 'workspace'
            ? $this->access->currentWorkspaceFor($request->user())
            : null;

        if ($scope === 'workspace' && ! $workspace) {
            return AiApiResponse::failure(
                $request,
                'workspace_context_required',
                'برای ساخت مکالمه Workspace باید عضویت فعال و Workspace جاری معتبر داشته باشید.',
                409,
            );
        }

        $conversation = AiConversation::query()->create([
            'user_id' => $request->user()->getKey(),
            'tenant_id' => $workspace?->tenant_id,
            'workspace_id' => $workspace?->getKey(),
            'scope' => $scope,
            'title' => $validator->validated()['title'] ?? null,
        ]);

        return AiApiResponse::success($request, [
            'conversation' => $this->present($conversation),
        ], 201);
    }

    public function show(Request $request, int $conversation): JsonResponse
    {
        $record = $this->access->findFor($request->user(), $conversation);
        $messages = $record->messages()->orderBy('id')->paginate(50);

        return AiApiResponse::success($request, [
            'conversation' => $this->present($record),
            'messages' => [
                'items' => collect($messages->items())->map(function ($message) use ($request, $record): array {
                    $metadata = is_array($message->metadata) ? $message->metadata : [];
                    $citations = is_array($metadata['citations'] ?? null)
                        ? array_values($metadata['citations'])
                        : [];
                    unset($metadata['citation_provenance']);

                    $voiceAudioPath = 'ai-voice/conversations/'.$record->getKey().'/messages/'.$message->getKey().'.wav';
                    $metadata['voice_audio_available'] = ($metadata['voice_audio_path'] ?? null) === $voiceAudioPath
                        && Storage::disk('local')->exists($voiceAudioPath);
                    unset(
                        $metadata['voice_audio_path'],
                        $metadata['voice_audio_mime_type'],
                        $metadata['voice_audio_size'],
                        $metadata['voice_audio_sha256'],
                    );

                    $isDraftOwner = (int) ($metadata['form_draft_owner_user_id'] ?? 0)
                        === (int) $request->user()->getAuthIdentifier();

                    if ($isDraftOwner && is_string($metadata['form_draft_encrypted'] ?? null)) {
                        try {
                            $draft = Crypt::decrypt($metadata['form_draft_encrypted']);
                            if (is_array($draft)) {
                                $metadata['form_draft'] = $draft;
                            }
                        } catch (Throwable) {
                            // Fail closed: corrupt or undecryptable private draft metadata is hidden.
                        }
                    }

                    unset(
                        $metadata['form_draft_encrypted'],
                        $metadata['form_draft_owner_user_id'],
                    );

                    if (! $isDraftOwner) {
                        unset($metadata['form_draft']);
                    }

                    return [
                        'id' => $message->getKey(),
                        'role' => $message->role,
                        'content' => $message->content,
                        'status' => $message->status,
                        'request_id' => $message->request_id,
                        'citations' => $citations,
                        'metadata' => $metadata,
                        'created_at' => $message->created_at?->toISOString(),
                    ];
                })->all(),
                'pagination' => [
                    'current_page' => $messages->currentPage(),
                    'last_page' => $messages->lastPage(),
                    'per_page' => $messages->perPage(),
                    'total' => $messages->total(),
                ],
            ],
        ]);
    }

    public function destroy(Request $request, int $conversation): JsonResponse
    {
        $record = $this->access->findFor($request->user(), $conversation);

        if ((int) $record->user_id !== (int) $request->user()->getKey()) {
            return AiApiResponse::failure(
                $request,
                'conversation_owner_required',
                'فقط سازنده مکالمه می‌تواند آن را حذف کند.',
                403,
            );
        }

        $lock = $this->conversationGate->acquire($record);

        if (! $lock) {
            return AiApiResponse::failure(
                $request,
                'conversation_busy',
                'این مکالمه در حال پردازش است و اکنون قابل حذف نیست.',
                409,
            );
        }

        try {
            if ($record->requests()->where('status', 'processing')->exists()) {
                return AiApiResponse::failure(
                    $request,
                    'conversation_busy',
                    'تا پایان پردازش فعال نمی‌توان این مکالمه را حذف کرد.',
                    409,
                );
            }

            foreach ($record->messages()->select(['id', 'metadata'])->cursor() as $message) {
                $metadata = is_array($message->metadata) ? $message->metadata : [];
                $path = 'ai-voice/conversations/'.$record->getKey().'/messages/'.$message->getKey().'.wav';

                if (($metadata['voice_audio_path'] ?? null) === $path) {
                    Storage::disk('local')->delete($path);
                }
            }

            $record->delete();

            return AiApiResponse::success($request, ['deleted' => true]);
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, mixed> */
    private function present(AiConversation $conversation): array
    {
        return [
            'id' => $conversation->getKey(),
            'scope' => $conversation->scope,
            'title' => $conversation->title,
            'workspace_id' => $conversation->workspace_id,
            'messages_count' => $conversation->messages_count ?? $conversation->messages()->count(),
            'last_message_at' => $conversation->last_message_at?->toISOString(),
            'created_at' => $conversation->created_at?->toISOString(),
            'updated_at' => $conversation->updated_at?->toISOString(),
        ];
    }
}
