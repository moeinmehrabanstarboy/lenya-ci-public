<?php

namespace App\Ai\Knowledge;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Jobs\ProcessAiKnowledgeSourceJob;
use App\Models\User;
use App\Services\Storage\TenantStorageQuotaService;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
            ->orderByDesc('id')
            ->limit(max(1, min(20, $limit)))
            ->get([
                'id', 'tenant_id', 'workspace_id', 'created_by', 'title', 'original_filename',
                'mime_type', 'file_size', 'checksum', 'storage_path', 'status',
                'processing_attempts', 'retention_until', 'processed_at', 'created_at',
                'updated_at', 'metadata',
            ]);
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
        return hash_hmac('sha256', implode("\0", [
            (string) $source->tenant_id,
            (string) $source->workspace_id,
            (string) $source->getKey(),
            (string) $source->created_by,
            (string) $source->title,
            (string) $source->original_filename,
            (string) $source->status,
            (string) $source->checksum,
            (string) $source->storage_path,
            (string) $source->mime_type,
            (string) $source->file_size,
            (string) $source->processing_attempts,
            $source->updated_at?->toISOString() ?? '',
        ]), (string) config('app.key'));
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

    /**
     * Promote a separately uploaded, ready PDF/image source as the next version of a current document.
     *
     * @return array{previous_source_id: int, source_id: int, title: string, version_number: int}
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
        $lock = Cache::lock('ai-knowledge-version:'.$tenantId.':'.$workspaceId.':'.$sourceId, 180);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'source_id' => 'This knowledge document is undergoing another version change. Refresh the catalog before retrying.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $tenantId,
                $workspaceId,
                $sourceId,
                $expectedUpdatedAt,
                $expectedRevision,
                $candidateSourceId,
                $candidateExpectedUpdatedAt,
                $candidateExpectedRevision,
            ): array {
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

    public function delete(User $user, int $sourceId): void
    {
        $workspace = $this->access->assertCanManage($user);
        $source = AiKnowledgeSource::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('deleted_at')
            ->findOrFail($sourceId);

        $source->forceFill(['status' => 'deleting'])->save();

        AiKnowledgeChunk::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('source_id', $source->getKey())
            ->delete();

        $disk = Storage::disk('local');
        $path = $source->storage_path;

        if ($path !== '' && $disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('The knowledge source is inaccessible while private-file cleanup is pending.');
        }

        $source->forceFill([
            'status' => 'deleted',
            'deleted_at' => now(),
            'storage_path' => '',
        ])->save();

        $this->storageQuota->releaseStoredFile(
            (int) $workspace->tenant_id,
            'ai_knowledge_source',
            (int) $source->getKey(),
        );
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
