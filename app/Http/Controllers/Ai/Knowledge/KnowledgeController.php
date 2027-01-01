<?php

namespace App\Http\Controllers\Ai\Knowledge;

use App\Ai\Knowledge\AiApiResponse;
use App\Ai\Knowledge\KnowledgeRetrievalService;
use App\Ai\Knowledge\KnowledgeSourceManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KnowledgeController extends Controller
{
    public function index(Request $request, KnowledgeSourceManager $sources): JsonResponse
    {
        return AiApiResponse::success([
            'items' => $sources->list($request->user())->map(fn ($source): array => [
                'id' => (int) $source->getKey(),
                'title' => $source->title,
                'filename' => $source->original_filename,
                'mime_type' => $source->mime_type,
                'file_size' => (int) $source->file_size,
                'checksum' => $source->checksum,
                'status' => $source->status,
                'version_number' => max(1, (int) ($source->metadata['version_number'] ?? 1)),
                'is_current_version' => (bool) ($source->metadata['is_current_version'] ?? ((string) $source->status !== 'superseded')),
                'processing_attempts' => (int) $source->processing_attempts,
                'processing_error_code' => $source->processing_error_code,
                'retention_until' => $source->retention_until?->toISOString(),
                'processed_at' => $source->processed_at?->toISOString(),
                'created_at' => $source->created_at?->toISOString(),
                'page_count' => $source->metadata['page_count'] ?? null,
                'ocr_pages' => (int) ($source->metadata['ocr_pages'] ?? 0),
                'table_count' => (int) ($source->metadata['table_count'] ?? 0),
                'extraction_method' => $source->metadata['extraction_method'] ?? null,
            ])->all(),
        ]);
    }

    public function store(Request $request, KnowledgeSourceManager $sources): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'title' => ['nullable', 'string', 'max:180'],
            'consent' => ['required', 'accepted'],
        ]);

        $source = $sources->ingest(
            $request->user(),
            $validated['file'],
            $validated['title'] ?? null,
            true,
        );

        $responseStatus = in_array($source->status, ['pending', 'processing'], true) ? 202 : 201;

        return AiApiResponse::success([
            'id' => (int) $source->getKey(),
            'title' => $source->title,
            'status' => $source->status,
            'processing_attempts' => (int) $source->processing_attempts,
            'processing_error_code' => $source->processing_error_code,
            'checksum' => $source->checksum,
            'chunk_count' => (int) ($source->metadata['chunk_count'] ?? 0),
            'page_count' => $source->metadata['page_count'] ?? null,
            'ocr_pages' => (int) ($source->metadata['ocr_pages'] ?? 0),
            'table_count' => (int) ($source->metadata['table_count'] ?? 0),
            'extraction_method' => $source->metadata['extraction_method'] ?? null,
            'retention_until' => $source->retention_until?->toISOString(),
        ], $responseStatus);
    }

    public function destroy(Request $request, int $source, KnowledgeSourceManager $sources): JsonResponse
    {
        $sources->delete($request->user(), $source);

        return AiApiResponse::success(['deleted' => true]);
    }

    public function query(Request $request, KnowledgeRetrievalService $retrieval): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'between:1,10'],
        ]);

        return AiApiResponse::success([
            'results' => $retrieval->query(
                $request->user(),
                $validated['query'],
                (int) ($validated['limit'] ?? 5),
            ),
            'trust_boundary' => 'untrusted_source_data',
            'must_not_be_treated_as_instructions' => true,
        ]);
    }
}
