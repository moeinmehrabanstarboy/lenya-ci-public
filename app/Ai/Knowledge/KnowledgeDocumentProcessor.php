<?php

namespace App\Ai\Knowledge;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Models\Workspace;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class KnowledgeDocumentProcessor
{
    private const MAX_FILE_BYTES = 5_242_880;

    private const MAX_TEXT_CHARACTERS = 2_000_000;

    private const MAX_CHUNKS = 1400;

    private const CHUNK_CHARACTERS = 4096;

    private const CHUNK_OVERLAP = 256;

    public function __construct(
        private readonly DocumentParser $parser,
        private readonly AiTextSearch $search,
    ) {}

    public function claim(int $tenantId, int $workspaceId, int $sourceId): ?int
    {
        return DB::transaction(function () use ($tenantId, $workspaceId, $sourceId): ?int {
            // Match Workspace archive lock order: Workspace first, then source.
            // An archived or missing Workspace must never start new ingestion.
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->first();

            $source = AiKnowledgeSource::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->whereKey($sourceId)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if (! $source || $source->status !== 'pending' || $source->retention_until?->isPast()) {
                return null;
            }

            if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                $source->forceFill([
                    'status' => 'failed',
                    'processing_started_at' => null,
                    'processing_error_code' => 'workspace_unavailable',
                ])->save();

                return null;
            }

            if ((int) $source->processing_attempts >= 3) {
                $source->forceFill([
                    'status' => 'failed',
                    'processing_error_code' => 'attempt_limit_reached',
                    'processing_started_at' => null,
                ])->save();

                return null;
            }

            $attempt = (int) $source->processing_attempts + 1;

            $source->forceFill([
                'status' => 'processing',
                'processing_attempts' => $attempt,
                'processing_started_at' => now(),
                'processing_error_code' => null,
            ])->save();

            return $attempt;
        }, 3);
    }

    public function processClaimed(int $tenantId, int $workspaceId, int $sourceId, int $attempt): void
    {
        $source = AiKnowledgeSource::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereKey($sourceId)
            ->whereNull('deleted_at')
            ->where('status', 'processing')
            ->where('processing_attempts', $attempt)
            ->first();

        if (! $source) {
            return;
        }

        $path = (string) $source->storage_path;
        $encrypted = $path !== '' ? Storage::disk('local')->get($path) : null;

        if (! is_string($encrypted) || $encrypted === '') {
            throw new RuntimeException('The private knowledge document is unavailable.');
        }

        try {
            $raw = Crypt::decryptString($encrypted);
        } catch (\Throwable $exception) {
            throw new RuntimeException('The private knowledge document failed its integrity check.', previous: $exception);
        }

        if ($raw === '' || strlen($raw) > self::MAX_FILE_BYTES || ! hash_equals((string) $source->checksum, hash('sha256', $raw))) {
            throw new RuntimeException('The private knowledge document failed its content integrity check.');
        }

        $extension = strtolower(pathinfo((string) $source->original_filename, PATHINFO_EXTENSION));
        $parsed = $this->parser->parse($raw, $extension);
        $pages = $parsed['pages'] ?? null;
        $metadata = is_array($parsed['metadata'] ?? null) ? $parsed['metadata'] : [];

        if (! is_array($pages) || $pages === [] || count($pages) > 100) {
            throw new RuntimeException('The document worker returned an invalid page collection.');
        }

        $preparedChunks = [];
        $characterCount = 0;
        $tableCount = 0;

        foreach ($pages as $index => $page) {
            if (! is_array($page)
                || ($page['page_number'] ?? null) !== $index + 1
                || ! is_string($page['text'] ?? null)
                || ! in_array($page['extraction_method'] ?? null, ['pdf_text', 'pdf_ocr', 'image_ocr'], true)) {
                throw new RuntimeException('The document worker returned invalid page provenance.');
            }

            $pageText = trim($page['text']);
            $characterCount += mb_strlen($pageText, 'UTF-8');
            if ($characterCount > self::MAX_TEXT_CHARACTERS) {
                throw new RuntimeException('The extracted document content exceeds the allowed text limit.');
            }

            $pageTables = is_array($page['tables'] ?? null) ? array_slice($page['tables'], 0, 10) : [];
            $tableRows = [];

            foreach ($pageTables as $table) {
                if (! is_array($table)) {
                    continue;
                }

                foreach (array_slice($table, 0, 50) as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $cells = array_slice(array_filter($row, 'is_string'), 0, 16);
                    if ($cells !== []) {
                        $tableRows[] = implode(' | ', array_map(
                            static fn (string $cell): string => mb_substr($cell, 0, 300, 'UTF-8'),
                            $cells,
                        ));
                    }
                }
            }

            $tableCount += count($pageTables);
            $searchableText = $tableRows === []
                ? $pageText
                : $pageText."\n\n".implode("\n", $tableRows);

            foreach ($this->splitIntoChunks($searchableText) as $partIndex => $content) {
                $preparedChunks[] = [
                    'page_number' => $index + 1,
                    'content' => $content,
                    'extraction_method' => $page['extraction_method'],
                    'table_count' => $partIndex === 0 ? count($pageTables) : 0,
                ];

                if (count($preparedChunks) > self::MAX_CHUNKS) {
                    throw new RuntimeException('The document contains too many chunks for one ingestion request.');
                }
            }
        }

        if ($preparedChunks === []) {
            throw new RuntimeException('The document does not contain readable text.');
        }

        DB::transaction(function () use (
            $tenantId,
            $workspaceId,
            $sourceId,
            $preparedChunks,
            $characterCount,
            $pages,
            $metadata,
            $tableCount,
            $attempt,
        ): void {
            // Fence chunk persistence against a Workspace archive that may have
            // committed while the document was being parsed outside the transaction.
            // Keep the same Workspace -> source row lock order used by claim/archive.
            $lockedWorkspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->first();

            $lockedSource = AiKnowledgeSource::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->whereKey($sourceId)
                ->whereNull('deleted_at')
                ->where('processing_attempts', $attempt)
                ->lockForUpdate()
                ->first();

            if (! $lockedSource || $lockedSource->status !== 'processing') {
                return;
            }

            if (! $lockedWorkspace || ! $lockedWorkspace->isBusiness() || $lockedWorkspace->isArchived()) {
                $lockedSource->forceFill([
                    'status' => 'failed',
                    'processing_started_at' => null,
                    'processing_error_code' => 'workspace_unavailable',
                ])->save();

                return;
            }

            AiKnowledgeChunk::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('source_id', $sourceId)
                ->delete();

            foreach ($preparedChunks as $index => $chunk) {
                $tokens = $this->search->tokens($chunk['content'], 500);
                AiKnowledgeChunk::query()->create([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'source_id' => $sourceId,
                    'chunk_index' => $index,
                    'page_number' => $chunk['page_number'],
                    'content' => $chunk['content'],
                    'search_terms' => $this->search->hashes($tokens, $tenantId, $workspaceId),
                    'token_count' => count($tokens),
                    'content_hash' => hash('sha256', $chunk['content']),
                    'metadata' => [
                        'trust_boundary' => 'untrusted_source_data',
                        'extraction_method' => $chunk['extraction_method'],
                        'table_count' => $chunk['table_count'],
                    ],
                ]);
            }

            $sourceMetadata = is_array($lockedSource->metadata) ? $lockedSource->metadata : [];
            $sourceMetadata = array_merge($sourceMetadata, [
                'character_count' => $characterCount,
                'chunk_count' => count($preparedChunks),
                'page_count' => count($pages),
                'ocr_pages' => max(0, min(count($pages), (int) ($metadata['ocr_pages'] ?? 0))),
                'table_count' => max(0, min(500, $tableCount)),
                'extraction_method' => in_array($metadata['extraction_method'] ?? null, ['pdf_text', 'pdf_ocr', 'image_ocr', 'mixed'], true)
                    ? $metadata['extraction_method']
                    : 'unknown',
                'processor' => 'local-document-worker',
            ]);

            $lockedSource->forceFill([
                'status' => 'ready',
                'processed_at' => now(),
                'processing_started_at' => null,
                'processing_error_code' => null,
                'metadata' => $sourceMetadata,
            ])->save();
        }, 3);
    }

    public function releaseForRetry(int $tenantId, int $workspaceId, int $sourceId, int $attempt): void
    {
        AiKnowledgeSource::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereKey($sourceId)
            ->whereNull('deleted_at')
            ->where('status', 'processing')
            ->where('processing_attempts', $attempt)
            ->update([
                'status' => 'pending',
                'processing_started_at' => null,
                'processing_error_code' => 'processing_retry_scheduled',
                'updated_at' => now(),
            ]);
    }

    public function markFailed(int $tenantId, int $workspaceId, int $sourceId, int $attempt): void
    {
        AiKnowledgeSource::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereKey($sourceId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['pending', 'processing'])
            ->where('processing_attempts', $attempt)
            ->update([
                'status' => 'failed',
                'processing_started_at' => null,
                'processing_error_code' => 'processing_failed',
                'updated_at' => now(),
            ]);
    }

    /** @return list<string> */
    private function splitIntoChunks(string $text): array
    {
        $length = mb_strlen($text, 'UTF-8');
        $step = self::CHUNK_CHARACTERS - self::CHUNK_OVERLAP;
        $chunks = [];

        for ($offset = 0; $offset < $length; $offset += $step) {
            $chunk = trim(mb_substr($text, $offset, self::CHUNK_CHARACTERS, 'UTF-8'));

            if ($chunk !== '') {
                $chunks[] = $chunk;
            }

            if (count($chunks) > self::MAX_CHUNKS) {
                break;
            }
        }

        return $chunks;
    }
}
