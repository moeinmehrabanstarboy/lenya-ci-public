<?php

namespace App\Ai\Knowledge;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Jobs\ProcessAiKnowledgeSourceJob;
use App\Models\User;
use App\Services\Storage\TenantStorageQuotaService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class KnowledgeSourceManager
{
    private const MAX_FILE_BYTES = 5_242_880;

    private const CHUNK_CHARACTERS = 4096;

    private const CHUNK_OVERLAP = 256;

    private const MAX_CHUNKS = 1400;

    private const TEXT_EXTENSIONS = ['txt', 'md', 'csv'];

    private const DOCUMENT_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff'];

    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly AiTextSearch $search,
        private readonly DocumentParser $parser,
        private readonly TenantStorageQuotaService $storageQuota,
    ) {}

    /** @return Collection<int, AiKnowledgeSource> */
    public function list(User $user): Collection
    {
        $workspace = $this->access->assertCanView($user);

        return AiKnowledgeSource::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('deleted_at')
            ->where('retention_until', '>', now())
            ->orderByDesc('created_at')
            ->limit(100)
            ->get([
                'id', 'title', 'original_filename', 'mime_type', 'file_size',
                'checksum', 'status', 'processing_attempts', 'processing_started_at', 'processing_error_code',
                'retention_until', 'processed_at', 'created_at', 'metadata',
            ]);
    }

    public function ingest(
        User $user,
        UploadedFile $file,
        ?string $title = null,
        bool $consent = false,
    ): AiKnowledgeSource {
        if (! $consent) {
            throw ValidationException::withMessages([
                'consent' => 'Explicit consent is required before ingesting a Workspace knowledge source.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        [$raw, $mimeType, $extension] = $this->readSafeUpload($file);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $checksum = hash('sha256', $raw);
        $lockKey = 'ai-knowledge-ingest:'.hash('sha256', $tenantId.':'.$workspaceId.':'.$checksum);
        $lock = Cache::lock($lockKey, max(60, min(360, (int) config('ai.document.timeout_seconds', 180) + 30)));

        try {
            $lock->block(10);
        } catch (LockTimeoutException $exception) {
            throw ValidationException::withMessages([
                'file' => 'This document is already being processed. Try again shortly.',
            ]);
        }

        try {
            $existing = AiKnowledgeSource::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('checksum', $checksum)
                ->whereIn('status', ['ready', 'pending', 'processing'])
                ->whereNull('deleted_at')
                ->where('retention_until', '>', now())
                ->orderByDesc('id')
                ->first();

            if ($existing) {
                return $existing;
            }

            if (in_array($extension, self::DOCUMENT_EXTENSIONS, true)) {
                return $this->queueDocument(
                    $user,
                    $file,
                    $title,
                    $raw,
                    $mimeType,
                    $checksum,
                    $tenantId,
                    $workspaceId,
                );
            }

            if (in_array($extension, self::TEXT_EXTENSIONS, true)) {
                $text = $this->decodeSafeText($raw);
                $pages = [[
                    'page_number' => null,
                    'text' => $text,
                    'extraction_method' => 'text',
                    'tables' => [],
                ]];
                $extractionMetadata = [
                    'page_count' => null,
                    'ocr_pages' => 0,
                    'table_count' => 0,
                    'extraction_method' => 'text',
                ];
            } else {
                $parsed = $this->parser->parse($raw, $extension);
                $pages = $parsed['pages'];
                $extractionMetadata = $parsed['metadata'];
            }

            $preparedChunks = [];
            $characterCount = 0;
            foreach ($pages as $page) {
                $pageText = trim((string) ($page['text'] ?? ''));
                $characterCount += mb_strlen($pageText, 'UTF-8');
                if ($pageText === '') {
                    continue;
                }

                $tableRows = [];
                $pageTables = is_array($page['tables'] ?? null) ? $page['tables'] : [];
                foreach (array_slice($pageTables, 0, 10) as $table) {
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

                // Table cells are appended to encrypted chunk content, never plaintext metadata.
                $searchablePageText = $tableRows === []
                    ? $pageText
                    : $pageText."\n\n".implode("\n", $tableRows);

                foreach ($this->splitIntoChunks($searchablePageText) as $partIndex => $content) {
                    $preparedChunks[] = [
                        'page_number' => is_int($page['page_number'] ?? null) ? $page['page_number'] : null,
                        'content' => $content,
                        'extraction_method' => (string) ($page['extraction_method'] ?? 'text'),
                        'table_count' => $partIndex === 0 ? count($pageTables) : 0,
                    ];
                    if (count($preparedChunks) > self::MAX_CHUNKS) {
                        throw ValidationException::withMessages([
                            'file' => 'The document contains too much text for one ingestion request.',
                        ]);
                    }
                }
            }

            if ($preparedChunks === []) {
                throw ValidationException::withMessages([
                    'file' => 'The document does not contain readable text.',
                ]);
            }

            $storagePath = 'ai-knowledge/'.$tenantId.'/'.$workspaceId.'/'.Str::uuid().'.'.$extension.'.enc';
            $encryptedContent = Crypt::encryptString($raw);
            $reservationId = $this->storageQuota->reserve(
                $tenantId,
                $workspaceId,
                (int) $user->getKey(),
                'local',
                $storagePath,
                strlen($encryptedContent),
            );

            if (! Storage::disk('local')->put($storagePath, $encryptedContent)) {
                $this->storageQuota->releaseReservation($reservationId);
                throw new RuntimeException('The private knowledge file could not be stored.');
            }

            try {
                $storedSize = (int) Storage::disk('local')->size($storagePath);
                if ($storedSize < 1 || $storedSize !== strlen($encryptedContent)) {
                    throw new RuntimeException('The private knowledge file size could not be verified.');
                }

                return DB::transaction(function () use (
                    $user, $file, $title, $tenantId, $workspaceId, $storagePath,
                    $raw, $mimeType, $checksum, $extension, $preparedChunks,
                    $characterCount, $extractionMetadata, $reservationId, $storedSize,
                ): AiKnowledgeSource {
                    $this->assertManageScope($user, $tenantId, $workspaceId);
                    $clientName = str_replace('\\', '/', $file->getClientOriginalName());
                    $originalName = mb_substr(basename($clientName), 0, 180, 'UTF-8');
                    $cleanTitle = trim((string) $title);
                    $source = AiKnowledgeSource::query()->create([
                        'tenant_id' => $tenantId,
                        'workspace_id' => $workspaceId,
                        'created_by' => $user->getKey(),
                        'title' => $cleanTitle !== ''
                            ? mb_substr($cleanTitle, 0, 180, 'UTF-8')
                            : mb_substr(pathinfo($originalName, PATHINFO_FILENAME), 0, 180, 'UTF-8'),
                        'original_filename' => $originalName,
                        'mime_type' => $mimeType,
                        'file_size' => strlen($raw),
                        'checksum' => $checksum,
                        'storage_path' => $storagePath,
                        'status' => 'processing',
                        'retention_until' => now()->addDays(180),
                        'metadata' => [
                            'character_count' => $characterCount,
                            'chunk_count' => count($preparedChunks),
                            'page_count' => $extractionMetadata['page_count'] ?? null,
                            'ocr_pages' => (int) ($extractionMetadata['ocr_pages'] ?? 0),
                            'table_count' => (int) ($extractionMetadata['table_count'] ?? 0),
                            'extraction_method' => (string) ($extractionMetadata['extraction_method'] ?? 'text'),
                            'processor' => in_array($extension, self::DOCUMENT_EXTENSIONS, true)
                                ? 'local-document-worker'
                                : 'laravel-text-parser',
                        ],
                    ]);

                    foreach ($preparedChunks as $index => $chunk) {
                        $tokens = $this->search->tokens($chunk['content'], 500);
                        $chunkMetadata = [
                            'trust_boundary' => 'untrusted_source_data',
                            'extraction_method' => $chunk['extraction_method'],
                        ];
                        $chunkMetadata['table_count'] = (int) $chunk['table_count'];

                        AiKnowledgeChunk::query()->create([
                            'tenant_id' => $tenantId,
                            'workspace_id' => $workspaceId,
                            'source_id' => $source->getKey(),
                            'chunk_index' => $index,
                            'page_number' => $chunk['page_number'],
                            'content' => $chunk['content'],
                            'search_terms' => $this->search->hashes($tokens, $tenantId, $workspaceId),
                            'token_count' => count($tokens),
                            'content_hash' => hash('sha256', $chunk['content']),
                            'metadata' => $chunkMetadata,
                        ]);
                    }

                    $source->forceFill(['status' => 'ready', 'processed_at' => now()])->save();
                    $this->storageQuota->commitReservation(
                        $reservationId,
                        'ai_knowledge_source',
                        (int) $source->getKey(),
                        $storedSize,
                    );

                    return $source->fresh();
                });
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($storagePath);
                $this->storageQuota->releaseReservation($reservationId);
                throw $exception;
            }
        } finally {
            $lock->release();
        }
    }

    private function queueDocument(
        User $user,
        UploadedFile $file,
        ?string $title,
        string $raw,
        string $mimeType,
        string $checksum,
        int $tenantId,
        int $workspaceId,
    ): AiKnowledgeSource {
        $clientName = str_replace(chr(92), '/', $file->getClientOriginalName());
        $originalName = mb_substr(basename($clientName), 0, 180, 'UTF-8');
        $cleanTitle = trim((string) $title);
        $storagePath = 'ai-knowledge/'.$tenantId.'/'.$workspaceId.'/'.Str::uuid().'.'.strtolower(pathinfo($originalName, PATHINFO_EXTENSION)).'.enc';
        $encryptedContent = Crypt::encryptString($raw);
        $reservationId = $this->storageQuota->reserve(
            $tenantId,
            $workspaceId,
            (int) $user->getKey(),
            'local',
            $storagePath,
            strlen($encryptedContent),
        );

        if (! Storage::disk('local')->put($storagePath, $encryptedContent)) {
            $this->storageQuota->releaseReservation($reservationId);
            throw new RuntimeException('The private knowledge file could not be stored.');
        }

        try {
            $storedSize = (int) Storage::disk('local')->size($storagePath);
            if ($storedSize < 1 || $storedSize !== strlen($encryptedContent)) {
                throw new RuntimeException('The private knowledge file size could not be verified.');
            }

            $source = DB::transaction(function () use (
                $user,
                $originalName,
                $cleanTitle,
                $raw,
                $mimeType,
                $checksum,
                $storagePath,
                $tenantId,
                $workspaceId,
                $reservationId,
                $storedSize,
            ): AiKnowledgeSource {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $source = AiKnowledgeSource::query()->create([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'created_by' => $user->getKey(),
                    'title' => $cleanTitle !== ''
                        ? mb_substr($cleanTitle, 0, 180, 'UTF-8')
                        : mb_substr(pathinfo($originalName, PATHINFO_FILENAME), 0, 180, 'UTF-8'),
                    'original_filename' => $originalName,
                    'mime_type' => $mimeType,
                    'file_size' => strlen($raw),
                    'checksum' => $checksum,
                    'storage_path' => $storagePath,
                    'status' => 'pending',
                    'processing_attempts' => 0,
                    'processing_started_at' => null,
                    'processing_error_code' => null,
                    'retention_until' => now()->addDays(180),
                    'metadata' => [
                        'character_count' => 0,
                        'chunk_count' => 0,
                        'page_count' => null,
                        'ocr_pages' => 0,
                        'table_count' => 0,
                        'extraction_method' => 'pending',
                        'processor' => 'local-document-worker',
                    ],
                ]);

                $this->storageQuota->commitReservation(
                    $reservationId,
                    'ai_knowledge_source',
                    (int) $source->getKey(),
                    $storedSize,
                );

                return $source;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);
            $this->storageQuota->releaseReservation($reservationId);
            throw $exception;
        }

        try {
            ProcessAiKnowledgeSourceJob::dispatch(
                $tenantId,
                $workspaceId,
                (int) $source->getKey(),
            )->onQueue('ai-documents');
        } catch (Throwable $exception) {
            $source->forceFill([
                'status' => 'failed',
                'processing_error_code' => 'queue_unavailable',
            ])->save();

            throw new RuntimeException('The local document queue is unavailable.', previous: $exception);
        }

        return $source->fresh();
    }

    /** @return Collection<int, AiKnowledgeSource> */
    public function listForManagement(User $user, int $limit = 20): Collection
    {
        $workspace = $this->access->assertCanManage($user);

        return AiKnowledgeSource::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('deleted_at')
            ->where('retention_until', '>', now())
            ->orderByDesc('created_at')
            ->limit(max(1, min(20, $limit)))
            ->get([
                'id', 'tenant_id', 'workspace_id', 'created_by', 'title', 'original_filename',
                'mime_type', 'file_size', 'status', 'processing_attempts', 'processing_started_at',
                'processing_error_code', 'retention_until', 'processed_at', 'deleted_at',
                'storage_path', 'created_at', 'updated_at', 'metadata', 'checksum',
            ]);
    }

    /**
     * Return a bounded, Workspace-scoped version history without exposing private file details.
     *
     * @return array{source: AiKnowledgeSource, sources: Collection<int, AiKnowledgeSource>, total: int, truncated: bool}
     */
    public function listVersionHistoryForManagement(User $user, int $sourceId, int $limit = 20): array
    {
        if ($sourceId < 1 || $limit < 1 || $limit > 20) {
            throw ValidationException::withMessages([
                'source_id' => 'A valid source identifier and a history limit between 1 and 20 are required.',
            ]);
        }

        $source = $this->findForManagement($user, $sourceId);
        $metadata = is_array($source->metadata) ? $source->metadata : [];
        $versionGroupId = $metadata['version_group_id'] ?? null;

        $query = AiKnowledgeSource::query()
            ->where('tenant_id', (int) $source->tenant_id)
            ->where('workspace_id', (int) $source->workspace_id)
            ->whereNull('deleted_at')
            ->where('retention_until', '>', now());

        if (is_string($versionGroupId) && Str::isUuid($versionGroupId)) {
            $query->where('metadata->version_group_id', $versionGroupId);
        } else {
            // Documents that have never been versioned still have a one-item history.
            $query->whereKey($source->getKey());
        }

        $total = (clone $query)->count();
        $records = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'created_by', 'title', 'original_filename',
                'mime_type', 'file_size', 'status', 'processing_attempts', 'processing_started_at',
                'processing_error_code', 'retention_until', 'processed_at', 'deleted_at',
                'storage_path', 'created_at', 'updated_at', 'metadata', 'checksum',
            ]);

        return [
            'source' => $source,
            'sources' => $records->take($limit)->values(),
            'total' => $total,
            'truncated' => $total > $limit,
        ];
    }

    public function findForManagement(User $user, int $sourceId): AiKnowledgeSource
    {
        $workspace = $this->access->assertCanManage($user);

        return AiKnowledgeSource::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('deleted_at')
            ->where('retention_until', '>', now())
            ->findOrFail($sourceId);
    }

    public function managementRevision(AiKnowledgeSource $source): string
    {
        $payload = implode("\0", [
            (string) $source->tenant_id,
            (string) $source->workspace_id,
            (string) $source->getKey(),
            (string) ($source->created_by ?? ''),
            (string) $source->title,
            (string) $source->original_filename,
            (string) $source->status,
            (string) $source->checksum,
            (string) $source->storage_path,
            (string) $source->mime_type,
            (string) $source->file_size,
            (string) ($source->processing_attempts ?? 0),
            $source->processing_started_at?->toISOString() ?? '',
            $source->processing_error_code ?? '',
            $source->retention_until?->toISOString() ?? '',
            $source->processed_at?->toISOString() ?? '',
            $source->deleted_at?->toISOString() ?? '',
            $source->updated_at?->toISOString() ?? '',
        ]);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    /**
     * Replace the content of a ready text source after exact revision revalidation.
     *
     * @return array{source_id: int, title: string, status: string, chunk_count: int, cleanup_pending: bool}
     */
    public function replaceTextIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
        string $content,
    ): array {
        if (trim($content) === ''
            || ! mb_check_encoding($content, 'UTF-8')
            || mb_strlen($content, 'UTF-8') > 2_400
            || strlen($content) > 9_600) {
            throw ValidationException::withMessages([
                'content' => 'Replacement text must be valid, non-empty UTF-8 between 1 and 2,400 characters (maximum 9,600 bytes).',
            ]);
        }

        $normalized = $this->decodeSafeText($content);
        $preparedChunks = $this->splitIntoChunks($normalized);
        if ($preparedChunks === [] || count($preparedChunks) > self::MAX_CHUNKS) {
            throw ValidationException::withMessages([
                'content' => 'The replacement text does not produce a valid searchable document.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge source is undergoing another lifecycle change. Check its status before retrying.',
            ]);
        }

        try {
            $newStoragePath = null;
            $source = $this->findForManagement($user, $sourceId);
            $actualUpdatedAt = $source->updated_at?->toISOString() ?? '';
            if ($actualUpdatedAt === ''
                || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
                || ! hash_equals($this->managementRevision($source), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'The knowledge source changed after it was reviewed. Request a new preview.',
                ]);
            }

            $extension = strtolower(pathinfo((string) $source->original_filename, PATHINFO_EXTENSION));
            if ($source->status !== 'ready' || ! in_array($extension, self::TEXT_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    'source_id' => 'Only ready TXT, Markdown and CSV knowledge sources can be replaced through this text action. Binary document replacement is not supported.',
                ]);
            }

            $checksum = hash('sha256', $content);
            if (hash_equals((string) $source->checksum, $checksum)) {
                return [
                    'source_id' => (int) $source->getKey(),
                    'title' => (string) $source->title,
                    'status' => 'unchanged',
                    'chunk_count' => max(0, (int) (($source->metadata ?? [])['chunk_count'] ?? 0)),
                    'cleanup_pending' => false,
                ];
            }

            $oldStoragePath = (string) $source->storage_path;
            if ($oldStoragePath === '' || ! Storage::disk('local')->exists($oldStoragePath)) {
                throw ValidationException::withMessages([
                    'source_id' => 'The existing encrypted source file is unavailable and cannot be replaced safely.',
                ]);
            }

            $oldCiphertext = Storage::disk('local')->get($oldStoragePath);
            if (! is_string($oldCiphertext) || $oldCiphertext === '') {
                throw ValidationException::withMessages([
                    'source_id' => 'The existing encrypted source file could not be verified.',
                ]);
            }

            try {
                $oldRaw = Crypt::decryptString($oldCiphertext);
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'source_id' => 'The existing encrypted source file failed its integrity check.',
                ]);
            }

            if (! hash_equals((string) $source->checksum, hash('sha256', $oldRaw))) {
                throw ValidationException::withMessages([
                    'source_id' => 'The existing source content checksum does not match its stored revision.',
                ]);
            }

            $mimeType = match ($extension) {
                'md' => 'text/markdown',
                'csv' => 'text/csv',
                default => 'text/plain',
            };
            $newStoragePath = 'ai-knowledge/'.$tenantId.'/'.$workspaceId.'/'.Str::uuid().'.'.$extension.'.enc';
            $encryptedContent = Crypt::encryptString($content);
            $reservationId = $this->storageQuota->reserve(
                $tenantId,
                $workspaceId,
                (int) $user->getKey(),
                'local',
                $newStoragePath,
                strlen($encryptedContent),
            );
            if (! Storage::disk('local')->put($newStoragePath, $encryptedContent)) {
                $this->storageQuota->releaseReservation($reservationId);
                throw new RuntimeException('The replacement knowledge file could not be stored.');
            }

            try {
                $storedSize = (int) Storage::disk('local')->size($newStoragePath);
                if ($storedSize < 1 || $storedSize !== strlen($encryptedContent)) {
                    throw new RuntimeException('The replacement knowledge file size could not be verified.');
                }
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($newStoragePath);
                $this->storageQuota->releaseReservation($reservationId);
                throw $exception;
            }

            try {
                $result = DB::transaction(function () use (
                    $user,
                    $tenantId,
                    $workspaceId,
                    $sourceId,
                    $expectedUpdatedAt,
                    $expectedRevision,
                    $newStoragePath,
                    $reservationId,
                    $storedSize,
                    $mimeType,
                    $content,
                    $checksum,
                    $preparedChunks,
                    $normalized,
                ): array {
                    $this->assertManageScope($user, $tenantId, $workspaceId);
                    $lockedSource = AiKnowledgeSource::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->whereNull('deleted_at')
                        ->where('retention_until', '>', now())
                        ->lockForUpdate()
                        ->findOrFail($sourceId);

                    $actualUpdatedAt = $lockedSource->updated_at?->toISOString() ?? '';
                    $extension = strtolower(pathinfo((string) $lockedSource->original_filename, PATHINFO_EXTENSION));
                    if ($actualUpdatedAt === ''
                        || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
                        || ! hash_equals($this->managementRevision($lockedSource), $expectedRevision)
                        || $lockedSource->status !== 'ready'
                        || ! in_array($extension, self::TEXT_EXTENSIONS, true)) {
                        throw ValidationException::withMessages([
                            'expected_revision' => 'The knowledge source changed or left the ready state after it was reviewed. Request a new preview.',
                        ]);
                    }

                    AiKnowledgeChunk::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('source_id', $sourceId)
                        ->delete();

                    foreach ($preparedChunks as $index => $chunkContent) {
                        $tokens = $this->search->tokens($chunkContent, 500);
                        AiKnowledgeChunk::query()->create([
                            'tenant_id' => $tenantId,
                            'workspace_id' => $workspaceId,
                            'source_id' => $sourceId,
                            'chunk_index' => $index,
                            'page_number' => null,
                            'content' => $chunkContent,
                            'search_terms' => $this->search->hashes($tokens, $tenantId, $workspaceId),
                            'token_count' => count($tokens),
                            'content_hash' => hash('sha256', $chunkContent),
                            'metadata' => [
                                'trust_boundary' => 'untrusted_source_data',
                                'extraction_method' => 'text',
                                'table_count' => 0,
                            ],
                        ]);
                    }

                    $metadata = is_array($lockedSource->metadata) ? $lockedSource->metadata : [];
                    $lockedSource->forceFill([
                        'mime_type' => $mimeType,
                        'file_size' => strlen($content),
                        'checksum' => $checksum,
                        'storage_path' => $newStoragePath,
                        'status' => 'ready',
                        'processing_started_at' => null,
                        'processing_error_code' => null,
                        'processed_at' => now(),
                        'metadata' => array_merge($metadata, [
                            'character_count' => mb_strlen($normalized, 'UTF-8'),
                            'chunk_count' => count($preparedChunks),
                            'page_count' => null,
                            'ocr_pages' => 0,
                            'table_count' => 0,
                            'extraction_method' => 'text',
                            'processor' => 'approved-text-replacement',
                        ]),
                    ])->save();
                    $this->storageQuota->commitReservation(
                        $reservationId,
                        'ai_knowledge_source',
                        (int) $lockedSource->getKey(),
                        $storedSize,
                    );

                    return [
                        'source_id' => (int) $lockedSource->getKey(),
                        'title' => (string) $lockedSource->title,
                        'chunk_count' => count($preparedChunks),
                    ];
                }, 3);
            } catch (Throwable $exception) {
                if (is_string($newStoragePath) && $newStoragePath !== '') {
                    Storage::disk('local')->delete($newStoragePath);
                }
                $this->storageQuota->releaseReservation($reservationId);
                throw $exception;
            }

            try {
                $cleanupPending = ! Storage::disk('local')->delete($oldStoragePath);
            } catch (Throwable) {
                $cleanupPending = true;
            }

            if ($cleanupPending) {
                try {
                    $updatedSource = AiKnowledgeSource::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->find($result['source_id']);
                    if ($updatedSource) {
                        $metadata = is_array($updatedSource->metadata) ? $updatedSource->metadata : [];
                        $retiredPaths = is_array($metadata['retired_storage_paths'] ?? null)
                            ? array_values(array_filter($metadata['retired_storage_paths'], 'is_string'))
                            : [];
                        $retiredPaths[] = $oldStoragePath;
                        $metadata['retired_storage_paths'] = array_slice(array_values(array_unique($retiredPaths)), -10);
                        $updatedSource->forceFill(['metadata' => $metadata])->save();
                    }
                } catch (Throwable) {
                    // The replacement is already committed; surface pending cleanup without rolling it back.
                }
            }

            if (! $cleanupPending) {
                $this->storageQuota->releaseStoredFile(
                    $tenantId,
                    'ai_knowledge_source',
                    (int) $result['source_id'],
                    $oldStoragePath,
                );
            }

            return [
                ...$result,
                'status' => 'updated',
                'cleanup_pending' => $cleanupPending,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Update only the human-readable source title after validating its current lifecycle revision.
     *
     * @return array{source_id: int, title: string, status: string}
     */
    public function updateTitleIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
        string $title,
    ): array {
        $title = trim($title);
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180) {
            throw ValidationException::withMessages([
                'title' => 'The source title must contain between 1 and 180 characters.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge source is undergoing another lifecycle change. Check its status before retrying.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $user,
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
                $title,
            ): array {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $source = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($sourceId);

                $actualUpdatedAt = $source->updated_at?->toISOString() ?? '';
                if ($actualUpdatedAt === ''
                    || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($source), $expectedRevision)) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'The knowledge source changed after it was reviewed. Request a new preview.',
                    ]);
                }

                if (! in_array((string) $source->status, ['ready', 'failed'], true)) {
                    throw ValidationException::withMessages([
                        'source_id' => 'Only ready or failed sources can have their title updated.',
                    ]);
                }

                $source->forceFill(['title' => $title])->save();

                return [
                    'source_id' => (int) $source->getKey(),
                    'title' => (string) $source->title,
                    'status' => (string) $source->status,
                ];
            }, 3);
        } finally {
            $lock->release();
        }
    }

    /**
     * Queue a fresh local processing attempt for one failed document without changing its encrypted source file.
     *
     * @return array{source_id: int, title: string, status: string}
     */
    public function reprocessIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
    ): array {
        $workspace = $this->access->assertCanManage($user);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge source is already being reprocessed. Check its status before retrying.',
            ]);
        }

        try {
            $dispatch = DB::transaction(function () use (
                $user,
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
            ): array {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $source = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($sourceId);

                $actualUpdatedAt = $source->updated_at?->toISOString() ?? '';
                if ($actualUpdatedAt === ''
                    || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($source), $expectedRevision)) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'The knowledge source changed after it was reviewed. Request a new preview.',
                    ]);
                }

                $extension = strtolower(pathinfo((string) $source->original_filename, PATHINFO_EXTENSION));
                if ($source->status !== 'failed'
                    || ! in_array($extension, self::DOCUMENT_EXTENSIONS, true)) {
                    throw ValidationException::withMessages([
                        'source_id' => 'Only failed local document jobs can be reprocessed. The source must not be pending, processing or ready.',
                    ]);
                }

                $storagePath = (string) $source->storage_path;
                if ($storagePath === '' || ! Storage::disk('local')->exists($storagePath)) {
                    throw ValidationException::withMessages([
                        'source_id' => 'The encrypted source file is unavailable and cannot be reprocessed.',
                    ]);
                }

                $metadata = is_array($source->metadata) ? $source->metadata : [];
                $source->forceFill([
                    'status' => 'pending',
                    'processing_attempts' => 0,
                    'processing_started_at' => null,
                    'processing_error_code' => null,
                    'processed_at' => null,
                    'metadata' => array_merge($metadata, [
                        'chunk_count' => 0,
                        'page_count' => null,
                        'ocr_pages' => 0,
                        'table_count' => 0,
                        'extraction_method' => 'pending',
                        'processor' => 'local-document-worker',
                    ]),
                ])->save();

                return [
                    'source_id' => (int) $source->getKey(),
                    'title' => (string) $source->title,
                ];
            }, 3);

            try {
                ProcessAiKnowledgeSourceJob::dispatch(
                    $tenantId,
                    $workspaceId,
                    $dispatch['source_id'],
                )->onQueue('ai-documents');
            } catch (Throwable $exception) {
                AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereKey($dispatch['source_id'])
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'failed',
                        'processing_error_code' => 'queue_unavailable',
                        'updated_at' => now(),
                    ]);

                throw new RuntimeException('The local document queue is unavailable.', previous: $exception);
            }

            return [
                'source_id' => $dispatch['source_id'],
                'title' => $dispatch['title'],
                'status' => 'pending',
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Delete an approved source only when its current revision still matches.
     * The deleting state is committed before file cleanup so an interrupted cleanup
     * can be safely retried; retrieval already excludes sources outside "ready".
     *
     * @return array{source_id: int, title: string, status: string}
     */
    public function promoteDocumentVersionIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
        int $candidateSourceId,
        string $candidateExpectedUpdatedAt,
        string $candidateExpectedRevision,
    ): array {
        if ($sourceId < 1 || $candidateSourceId < 1 || $sourceId === $candidateSourceId) {
            throw ValidationException::withMessages([
                'candidate_source_id' => 'Choose a different uploaded document as the new version.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw ValidationException::withMessages(['workspace' => 'Document versioning requires an active business Workspace.']);
        }
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge document is undergoing another version change. Refresh the catalog before retrying.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $user,
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
                $candidateSourceId,
                $candidateExpectedUpdatedAt,
                $candidateExpectedRevision,
            ): array {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $sources = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now())
                    ->whereIn('id', [$sourceId, $candidateSourceId])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn (AiKnowledgeSource $source): int => (int) $source->getKey());

                if ($sources->count() !== 2) {
                    throw ValidationException::withMessages([
                        'candidate_source_id' => 'Both documents must exist in the authenticated active Workspace and remain within retention.',
                    ]);
                }

                /** @var AiKnowledgeSource $current */
                $current = $sources->get($sourceId);
                /** @var AiKnowledgeSource $candidate */
                $candidate = $sources->get($candidateSourceId);

                $currentUpdatedAt = $current->updated_at?->toISOString() ?? '';
                if ($currentUpdatedAt === ''
                    || ! hash_equals($currentUpdatedAt, $expectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($current), $expectedRevision)) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'The current document changed after it was reviewed. Request a new preview.',
                    ]);
                }

                $candidateUpdatedAt = $candidate->updated_at?->toISOString() ?? '';
                if ($candidateUpdatedAt === ''
                    || ! hash_equals($candidateUpdatedAt, $candidateExpectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($candidate), $candidateExpectedRevision)) {
                    throw ValidationException::withMessages([
                        'candidate_expected_revision' => 'The uploaded candidate changed after it was reviewed. Request a new preview.',
                    ]);
                }

                if ($current->status !== 'ready' || $candidate->status !== 'ready') {
                    throw ValidationException::withMessages([
                        'candidate_source_id' => 'Both the current and replacement documents must be fully processed and ready.',
                    ]);
                }

                $currentExtension = strtolower(pathinfo((string) $current->original_filename, PATHINFO_EXTENSION));
                $candidateExtension = strtolower(pathinfo((string) $candidate->original_filename, PATHINFO_EXTENSION));
                $currentIsPdf = $currentExtension === 'pdf';
                $candidateIsPdf = $candidateExtension === 'pdf';
                if (! in_array($currentExtension, self::DOCUMENT_EXTENSIONS, true)
                    || ! in_array($candidateExtension, self::DOCUMENT_EXTENSIONS, true)
                    || $currentIsPdf !== $candidateIsPdf) {
                    throw ValidationException::withMessages([
                        'candidate_source_id' => 'PDF documents can only be replaced by another PDF; image documents can only be replaced by another supported image.',
                    ]);
                }

                if (hash_equals((string) $current->checksum, (string) $candidate->checksum)) {
                    throw ValidationException::withMessages([
                        'candidate_source_id' => 'The uploaded candidate is identical to the current document and cannot create a new version.',
                    ]);
                }

                $currentMetadata = is_array($current->metadata) ? $current->metadata : [];
                $candidateMetadata = is_array($candidate->metadata) ? $candidate->metadata : [];
                if (($currentMetadata['is_current_version'] ?? true) !== true
                    || ($candidateMetadata['is_current_version'] ?? true) !== true
                    || isset($candidateMetadata['version_group_id'])) {
                    throw ValidationException::withMessages([
                        'candidate_source_id' => 'Select the current document and a newly uploaded standalone candidate, not an earlier version.',
                    ]);
                }

                foreach ([$current, $candidate] as $document) {
                    $path = (string) $document->storage_path;
                    if ($path === '' || ! Storage::disk('local')->exists($path)) {
                        throw ValidationException::withMessages([
                            'candidate_source_id' => 'A private encrypted document file is unavailable; version promotion was stopped.',
                        ]);
                    }

                    $ciphertext = Storage::disk('local')->get($path);
                    if (! is_string($ciphertext) || $ciphertext === '') {
                        throw ValidationException::withMessages([
                            'candidate_source_id' => 'A private encrypted document file could not be verified.',
                        ]);
                    }

                    try {
                        $plaintext = Crypt::decryptString($ciphertext);
                    } catch (Throwable) {
                        throw ValidationException::withMessages([
                            'candidate_source_id' => 'A private encrypted document failed its integrity check.',
                        ]);
                    }

                    if (! hash_equals((string) $document->checksum, hash('sha256', $plaintext))) {
                        throw ValidationException::withMessages([
                            'candidate_source_id' => 'A document checksum does not match its encrypted file.',
                        ]);
                    }

                    if (! AiKnowledgeChunk::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('source_id', $document->getKey())
                        ->exists()) {
                        throw ValidationException::withMessages([
                            'candidate_source_id' => 'Both documents must contain a completed searchable index before version promotion.',
                        ]);
                    }
                }

                $versionGroupId = $currentMetadata['version_group_id'] ?? (string) Str::uuid();
                if (! is_string($versionGroupId) || ! Str::isUuid($versionGroupId)) {
                    throw ValidationException::withMessages([
                        'source_id' => 'The current document version history is invalid and cannot be extended safely.',
                    ]);
                }

                $currentVersion = (int) ($currentMetadata['version_number'] ?? 1);
                if ($currentVersion < 1 || $currentVersion >= 999_999) {
                    throw ValidationException::withMessages([
                        'source_id' => 'The document version number is outside the supported range.',
                    ]);
                }

                $nextVersion = $currentVersion + 1;
                $timestamp = now();

                $current->forceFill([
                    'status' => 'superseded',
                    'metadata' => array_merge($currentMetadata, [
                        'version_group_id' => $versionGroupId,
                        'version_number' => $currentVersion,
                        'is_current_version' => false,
                        'superseded_by_source_id' => (int) $candidate->getKey(),
                        'superseded_at' => $timestamp->toISOString(),
                    ]),
                ])->save();

                $candidate->forceFill([
                    'title' => (string) $current->title,
                    'metadata' => array_merge($candidateMetadata, [
                        'version_group_id' => $versionGroupId,
                        'version_number' => $nextVersion,
                        'is_current_version' => true,
                        'previous_source_id' => (int) $current->getKey(),
                        'activated_at' => $timestamp->toISOString(),
                    ]),
                ])->save();

                return [
                    'previous_source_id' => (int) $current->getKey(),
                    'source_id' => (int) $candidate->getKey(),
                    'title' => (string) $candidate->title,
                    'version_number' => $nextVersion,
                ];
            }, 3);
        } finally {
            $lock->release();
        }
    }

    /**
     * Restore a retained superseded document as the active version without deleting history.
     *
     * @return array{previous_source_id: int, source_id: int, title: string, version_number: int, restored_from_version: int}
     */
    public function restoreDocumentVersionIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
        int $historicalSourceId,
        string $historicalExpectedUpdatedAt,
        string $historicalExpectedRevision,
    ): array {
        if ($sourceId < 1 || $historicalSourceId < 1 || $sourceId === $historicalSourceId) {
            throw ValidationException::withMessages([
                'historical_source_id' => 'Choose a different retained document version to restore.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw ValidationException::withMessages(['workspace' => 'Document version restoration requires an active business Workspace.']);
        }

        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge document is undergoing another version change. Refresh the catalog before retrying.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $user,
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
                $historicalSourceId,
                $historicalExpectedUpdatedAt,
                $historicalExpectedRevision,
            ): array {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $sources = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now())
                    ->whereIn('id', [$sourceId, $historicalSourceId])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn (AiKnowledgeSource $source): int => (int) $source->getKey());

                if ($sources->count() !== 2) {
                    throw ValidationException::withMessages([
                        'historical_source_id' => 'Both versions must exist in the authenticated active Workspace and remain within retention.',
                    ]);
                }

                /** @var AiKnowledgeSource $current */
                $current = $sources->get($sourceId);
                /** @var AiKnowledgeSource $historical */
                $historical = $sources->get($historicalSourceId);

                $currentUpdatedAt = $current->updated_at?->toISOString() ?? '';
                if ($currentUpdatedAt === ''
                    || ! hash_equals($currentUpdatedAt, $expectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($current), $expectedRevision)) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'The active document changed after it was reviewed. Request a new preview.',
                    ]);
                }

                $historicalUpdatedAt = $historical->updated_at?->toISOString() ?? '';
                if ($historicalUpdatedAt === ''
                    || ! hash_equals($historicalUpdatedAt, $historicalExpectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($historical), $historicalExpectedRevision)) {
                    throw ValidationException::withMessages([
                        'historical_expected_revision' => 'The retained version changed after it was reviewed. Request a new preview.',
                    ]);
                }

                if ($current->status !== 'ready' || $historical->status !== 'superseded') {
                    throw ValidationException::withMessages([
                        'historical_source_id' => 'Restore requires one active ready version and one retained superseded version.',
                    ]);
                }

                $currentMetadata = is_array($current->metadata) ? $current->metadata : [];
                $historicalMetadata = is_array($historical->metadata) ? $historical->metadata : [];
                $versionGroupId = $currentMetadata['version_group_id'] ?? null;
                if (! is_string($versionGroupId)
                    || ! Str::isUuid($versionGroupId)
                    || ! hash_equals($versionGroupId, (string) ($historicalMetadata['version_group_id'] ?? ''))
                    || ($currentMetadata['is_current_version'] ?? true) !== true
                    || ($historicalMetadata['is_current_version'] ?? true) !== false) {
                    throw ValidationException::withMessages([
                        'historical_source_id' => 'The selected source is not part of this document version history.',
                    ]);
                }

                $currentVersion = (int) ($currentMetadata['version_number'] ?? 0);
                $historicalVersion = (int) ($historicalMetadata['version_number'] ?? 0);
                if ($currentVersion < 1
                    || $currentVersion >= 999_999
                    || $historicalVersion < 1
                    || $historicalVersion >= $currentVersion) {
                    throw ValidationException::withMessages([
                        'historical_source_id' => 'The selected historical version or next version number is invalid.',
                    ]);
                }

                $currentExtension = strtolower(pathinfo((string) $current->original_filename, PATHINFO_EXTENSION));
                $historicalExtension = strtolower(pathinfo((string) $historical->original_filename, PATHINFO_EXTENSION));
                $currentIsPdf = $currentExtension === 'pdf';
                $historicalIsPdf = $historicalExtension === 'pdf';
                if (! in_array($currentExtension, self::DOCUMENT_EXTENSIONS, true)
                    || ! in_array($historicalExtension, self::DOCUMENT_EXTENSIONS, true)
                    || $currentIsPdf !== $historicalIsPdf
                    || hash_equals((string) $current->checksum, (string) $historical->checksum)) {
                    throw ValidationException::withMessages([
                        'historical_source_id' => 'The retained version does not match the active document type or content.',
                    ]);
                }

                foreach ([$current, $historical] as $document) {
                    $path = (string) $document->storage_path;
                    if ($path === '' || ! Storage::disk('local')->exists($path)) {
                        throw ValidationException::withMessages([
                            'historical_source_id' => 'A retained encrypted document is unavailable; restoration was stopped.',
                        ]);
                    }

                    $ciphertext = Storage::disk('local')->get($path);
                    if (! is_string($ciphertext) || $ciphertext === '') {
                        throw ValidationException::withMessages([
                            'historical_source_id' => 'A retained encrypted document could not be verified.',
                        ]);
                    }

                    try {
                        $plaintext = Crypt::decryptString($ciphertext);
                    } catch (Throwable) {
                        throw ValidationException::withMessages([
                            'historical_source_id' => 'A retained encrypted document failed its integrity check.',
                        ]);
                    }

                    if (! hash_equals((string) $document->checksum, hash('sha256', $plaintext))) {
                        throw ValidationException::withMessages([
                            'historical_source_id' => 'A retained document checksum does not match its encrypted file.',
                        ]);
                    }

                    if (! AiKnowledgeChunk::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('source_id', $document->getKey())
                        ->exists()) {
                        throw ValidationException::withMessages([
                            'historical_source_id' => 'Both versions must retain a completed searchable index before restoration.',
                        ]);
                    }
                }

                $nextVersion = $currentVersion + 1;
                $timestamp = now();
                $historicalMetadata['is_current_version'] = true;
                unset($historicalMetadata['superseded_by_source_id'], $historicalMetadata['superseded_at']);

                $current->forceFill([
                    'status' => 'superseded',
                    'metadata' => array_merge($currentMetadata, [
                        'is_current_version' => false,
                        'superseded_by_source_id' => (int) $historical->getKey(),
                        'superseded_at' => $timestamp->toISOString(),
                    ]),
                ])->save();

                $historical->forceFill([
                    'status' => 'ready',
                    'title' => (string) $current->title,
                    'metadata' => array_merge($historicalMetadata, [
                        'version_number' => $nextVersion,
                        'is_current_version' => true,
                        'previous_source_id' => (int) $current->getKey(),
                        'restored_from_version_number' => $historicalVersion,
                        'activated_at' => $timestamp->toISOString(),
                        'restored_at' => $timestamp->toISOString(),
                    ]),
                ])->save();

                return [
                    'previous_source_id' => (int) $current->getKey(),
                    'source_id' => (int) $historical->getKey(),
                    'title' => (string) $historical->title,
                    'version_number' => $nextVersion,
                    'restored_from_version' => $historicalVersion,
                ];
            }, 3);
        } finally {
            $lock->release();
        }
    }

    public function deleteIfRevision(
        User $user,
        int $sourceId,
        string $expectedUpdatedAt,
        string $expectedRevision,
    ): array {
        $workspace = $this->access->assertCanManage($user);
        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $lock = Cache::lock('ai-knowledge-lifecycle:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge source is already being deleted. Check its status before retrying.',
            ]);
        }

        try {
            $deletion = DB::transaction(function () use (
                $user,
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
            ): array {
                $this->assertManageScope($user, $tenantId, $workspaceId);
                $source = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('retention_until', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($sourceId);

                $actualUpdatedAt = $source->updated_at?->toISOString() ?? '';
                if ($actualUpdatedAt === ''
                    || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
                    || ! hash_equals($this->managementRevision($source), $expectedRevision)) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'The knowledge source changed after it was reviewed. Request a new preview.',
                    ]);
                }

                if (! in_array((string) $source->status, ['ready', 'failed', 'deleting'], true)) {
                    throw ValidationException::withMessages([
                        'source_id' => 'Only ready, failed or interrupted deletion sources can be deleted. Wait for processing to finish first.',
                    ]);
                }

                if ($source->status !== 'deleting') {
                    $source->forceFill(['status' => 'deleting'])->save();
                }

                return [
                    'source_id' => (int) $source->getKey(),
                    'title' => (string) $source->title,
                    'storage_path' => (string) $source->storage_path,
                ];
            }, 3);

            $disk = Storage::disk('local');
            if ($deletion['storage_path'] !== ''
                && $disk->exists($deletion['storage_path'])
                && ! $disk->delete($deletion['storage_path'])) {
                throw new RuntimeException('The private knowledge file cleanup is pending. The source remains unavailable while cleanup is retried.');
            }

            DB::transaction(function () use ($tenantId, $workspaceId, $deletion): void {
                $source = AiKnowledgeSource::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNull('deleted_at')
                    ->where('status', 'deleting')
                    ->lockForUpdate()
                    ->findOrFail($deletion['source_id']);

                AiKnowledgeChunk::query()
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('source_id', $source->getKey())
                    ->delete();

                $source->forceFill([
                    'status' => 'deleted',
                    'deleted_at' => now(),
                    'storage_path' => '',
                ])->save();
            }, 3);

            $this->storageQuota->releaseStoredFile(
                $tenantId,
                'ai_knowledge_source',
                (int) $deletion['source_id'],
                (string) $deletion['storage_path'],
            );

            return [
                'source_id' => $deletion['source_id'],
                'title' => $deletion['title'],
                'status' => 'deleted',
            ];
        } finally {
            $lock->release();
        }
    }

    public function delete(User $user, int $sourceId): void
    {
        $deletion = DB::transaction(function () use ($user, $sourceId): array {
            $workspace = $this->access->assertCanManage($user);
            $source = AiKnowledgeSource::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->findOrFail($sourceId);

            $source->forceFill(['status' => 'deleting'])->save();

            AiKnowledgeChunk::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('source_id', $source->getKey())
                ->delete();

            return [
                'tenant_id' => (int) $workspace->tenant_id,
                'workspace_id' => (int) $workspace->getKey(),
                'source_id' => (int) $source->getKey(),
                'storage_path' => (string) $source->storage_path,
            ];
        }, 3);

        $disk = Storage::disk('local');
        $path = $deletion['storage_path'];

        if ($path !== '' && $disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('The knowledge source is inaccessible while private-file cleanup is pending.');
        }

        AiKnowledgeSource::query()
            ->where('tenant_id', $deletion['tenant_id'])
            ->where('workspace_id', $deletion['workspace_id'])
            ->whereKey($deletion['source_id'])
            ->where('status', 'deleting')
            ->update([
                'status' => 'deleted',
                'deleted_at' => now(),
                'storage_path' => '',
                'updated_at' => now(),
            ]);

        $this->storageQuota->releaseStoredFile(
            $deletion['tenant_id'],
            'ai_knowledge_source',
            $deletion['source_id'],
            $path,
        );
    }

    private function assertManageScope(User $user, int $tenantId, int $workspaceId): void
    {
        $workspace = $this->access->assertCanManage($user);

        if (
            (int) $workspace->tenant_id !== $tenantId
            || (int) $workspace->getKey() !== $workspaceId
        ) {
            throw new AuthorizationException('The active Tenant and Workspace changed before the knowledge operation was committed.');
        }
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function readSafeUpload(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, [...self::TEXT_EXTENSIONS, ...self::DOCUMENT_EXTENSIONS], true)) {
            throw ValidationException::withMessages([
                'file' => 'Supported documents are TXT, Markdown, CSV, PDF, PNG, JPEG, WebP and TIFF.',
            ]);
        }

        $size = $file->getSize();
        if (! is_int($size) || $size < 1 || $size > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The document must be between 1 byte and 5 MB.',
            ]);
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded document could not be read.',
            ]);
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);
        if (! is_string($mimeType)) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file type could not be verified.',
            ]);
        }

        $raw = file_get_contents($realPath);
        if (! is_string($raw) || $raw === '' || strlen($raw) > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded document is empty or exceeds the size limit.',
            ]);
        }

        $allowedMimeTypes = match ($extension) {
            'txt', 'md' => ['text/plain', 'text/markdown'],
            'csv' => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
            'pdf' => ['application/pdf'],
            'png' => ['image/png'],
            'jpg', 'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'tif', 'tiff' => ['image/tiff', 'image/x-tiff'],
            default => [],
        };

        $mimeMatches = in_array($mimeType, $allowedMimeTypes, true);
        $verifiedPlainTextFallback = in_array($extension, self::TEXT_EXTENSIONS, true)
            && (
                str_starts_with(strtolower($mimeType), 'text/')
                || in_array($mimeType, ['application/octet-stream', 'binary/octet-stream'], true)
            )
            && ! str_contains($raw, "\0")
            && mb_check_encoding($raw, 'UTF-8')
            && preg_match('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', $raw) !== 1;

        if (! $mimeMatches && ! $verifiedPlainTextFallback) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file content does not match a supported document type.',
            ]);
        }

        if ($verifiedPlainTextFallback && ! $mimeMatches) {
            $mimeType = 'text/plain';
        }

        if ($extension === 'pdf' && ! str_starts_with($raw, '%PDF-')) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file is not a valid PDF container.',
            ]);
        }

        return [$raw, $mimeType, $extension];
    }

    private function decodeSafeText(string $raw): string
    {
        if (str_contains($raw, "\0") || ! mb_check_encoding($raw, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => 'Only valid UTF-8 text documents are supported.',
            ]);
        }

        $text = str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw;
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? '';
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '' || ! mb_check_encoding($text, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => 'The document does not contain readable text.',
            ]);
        }

        return $text;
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
