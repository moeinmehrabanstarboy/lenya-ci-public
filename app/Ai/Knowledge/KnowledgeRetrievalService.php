<?php

namespace App\Ai\Knowledge;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Models\User;

final class KnowledgeRetrievalService
{
    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly AiTextSearch $search,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function query(User $user, string $query, int $limit = 5): array
    {
        $workspace = $this->access->assertCanView($user);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $tokens = $this->search->tokens($query);

        if ($tokens === []) {
            return [];
        }

        $hashes = $this->search->hashes($tokens, $tenantId, $workspaceId);

        $candidates = AiKnowledgeChunk::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where(function ($builder) use ($hashes): void {
                foreach ($hashes as $index => $hash) {
                    if ($index === 0) {
                        $builder->whereJsonContains('search_terms', $hash);
                    } else {
                        $builder->orWhereJsonContains('search_terms', $hash);
                    }
                }
            })
            ->whereHas('source', function ($sourceQuery) use ($tenantId, $workspaceId): void {
                $sourceQuery->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('status', 'ready')
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now());
            })
            ->with('source')
            ->orderByDesc('created_at')
            ->limit(250)
            ->get();

        return $candidates
            ->map(function (AiKnowledgeChunk $chunk) use ($tokens): array {
                $content = (string) $chunk->content;
                $lower = $this->search->normalize($content);
                $score = 0;

                foreach ($tokens as $token) {
                    $score += min(5, substr_count($lower, $token));
                }

                return [
                    'score' => $score,
                    'chunk' => $chunk,
                    'snippet' => $this->search->snippet($content, $tokens),
                ];
            })
            ->filter(fn (array $candidate): bool => $candidate['score'] > 0)
            ->sortByDesc('score')
            ->take(max(1, min(10, $limit)))
            ->values()
            ->map(function (array $candidate): array {
                /** @var AiKnowledgeChunk $chunk */
                $chunk = $candidate['chunk'];
                $source = $chunk->source;

                return [
                    'source_id' => (int) $source->getKey(),
                    'source_title' => $source->title,
                    'source_filename' => $source->original_filename,
                    'source_checksum' => $source->checksum,
                    'snippet' => $candidate['snippet'],
                    'page' => $chunk->page_number,
                    'chunk_reference' => 'chunk-'.((int) $chunk->chunk_index + 1),
                    'chunk_id' => (int) $chunk->getKey(),
                    'trust_boundary' => 'untrusted_source_data',
                ];
            })
            ->all();
    }
}
