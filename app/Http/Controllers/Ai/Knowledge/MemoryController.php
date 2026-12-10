<?php

namespace App\Http\Controllers\Ai\Knowledge;

use App\Ai\Knowledge\AiApiResponse;
use App\Ai\Memory\MemoryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemoryController extends Controller
{
    public function index(Request $request, MemoryService $memories): JsonResponse
    {
        $validated = $request->validate(['scope' => ['sometimes', 'in:private,workspace']]);

        return AiApiResponse::success(
            $memories->list($request->user(), $validated['scope'] ?? 'private'),
        );
    }

    public function store(Request $request, MemoryService $memories): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:private,workspace'],
            'title' => ['required', 'string', 'max:160'],
            'content' => ['required', 'string', 'max:4000'],
            'consent' => ['required', 'accepted'],
            'source_type' => ['sometimes', 'in:manual,conversation,document'],
            'source_id' => ['nullable', 'string', 'max:191'],
            'source_title' => ['nullable', 'string', 'max:191'],
            'sensitivity' => ['sometimes', 'in:normal,confidential'],
            'conversation_id' => ['nullable', 'string', 'max:100'],
            'expires_in_days' => ['sometimes', 'integer', 'between:1,365'],
        ]);

        return AiApiResponse::success(
            $memories->create($request->user(), $validated['scope'], $validated),
            201,
        );
    }

    public function update(Request $request, int $memory, MemoryService $memories): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:private,workspace'],
            'title' => ['sometimes', 'string', 'max:160'],
            'content' => ['sometimes', 'string', 'max:4000'],
            'consent' => ['required', 'accepted'],
            'source_type' => ['sometimes', 'in:manual,conversation,document'],
            'source_id' => ['nullable', 'string', 'max:191'],
            'source_title' => ['nullable', 'string', 'max:191'],
            'sensitivity' => ['sometimes', 'in:normal,confidential'],
            'expires_in_days' => ['sometimes', 'integer', 'between:1,365'],
        ]);

        return AiApiResponse::success(
            $memories->update($request->user(), $memory, $validated['scope'], $validated),
        );
    }

    public function destroy(Request $request, int $memory, MemoryService $memories): JsonResponse
    {
        $validated = $request->validate(['scope' => ['required', 'in:private,workspace']]);
        $memories->delete($request->user(), $memory, $validated['scope']);

        return AiApiResponse::success(['deleted' => true]);
    }
}
