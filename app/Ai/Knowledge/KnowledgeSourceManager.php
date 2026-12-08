<?php

namespace App\Ai\Knowledge;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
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

    private const CHUNK_CHARACTERS = 1600;

    private const CHUNK_OVERLAP = 160;

    private const MAX_CHUNKS = 1200;

    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly AiTextSearch $search,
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
                'checksum', 'status', 'retention_until', 'processed_at', 'created_at',
            ]);
    }

    public function ingest(
        User $user,
        UploadedFile $file,
        ?string $title = null,
        bool $consent = false,
    ): AiKnowledgeSource
    {
        if (! $consent) {
            throw ValidationException::withMessages([
                'consent' => 'Explicit consent is required before ingesting a Workspace knowledge source.',
            ]);
        }

        $workspace = $this->access->assertCanManage($user);
        [$raw, $text, $mimeType, $extension] = $this->readSafeTextFile($file);

        $tenantId = (int) $workspace->tenant_id;
        $workspaceId = (int) $workspace->getKey();
        $storagePath = 'ai-knowledge/'.$tenantId.'/'.$workspaceId.'/'.Str::uuid().'.'.$extension;

        if (! Storage::disk('local')->put($storagePath, Crypt::encryptString($raw))) {
            throw new RuntimeException('The private knowledge file could not be stored.');
        }

        try {
            return DB::transaction(function () use (
                $user, $file, $title, $tenantId, $workspaceId,
                $storagePath, $raw, $text, $mimeType,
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
                    'checksum' => hash('sha256', $raw),
                    'storage_path' => $storagePath,
                    'status' => 'processing',
                    'retention_until' => now()->addDays(180),
                    'metadata' => [],
                ]);

                $chunks = $this->splitIntoChunks($text);

                if (count($chunks) > self::MAX_CHUNKS) {
                    throw ValidationException::withMessages([
                        'file' => 'The document contains too much text for one ingestion request.',
                    ]);
                }

                foreach ($chunks as $index => $content) {
                    $tokens = $this->search->tokens($content, 250);

                    AiKnowledgeChunk::query()->create([
                        'tenant_id' => $tenantId,
                        'workspace_id' => $workspaceId,
                        'source_id' => $source->getKey(),
                        'chunk_index' => $index,
                        'page_number' => null,
                        'content' => $content,
                        'search_terms' => $this->search->hashes($tokens, $tenantId, $workspaceId),
                        'token_count' => count($tokens),
                        'content_hash' => hash('sha256', $content),
                        'metadata' => ['trust_boundary' => 'untrusted_source_data'],
                    ]);
                }

                $source->forceFill([
                    'status' => 'ready',
                    'processed_at' => now(),
                    'metadata' => [
                        'character_count' => mb_strlen($text, 'UTF-8'),
                        'chunk_count' => count($chunks),
                    ],
                ])->save();

                return $source->fresh();
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);

            throw $exception;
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
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    private function readSafeTextFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['txt', 'md', 'csv'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Only plain text, Markdown and CSV documents are supported.',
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

        if (! in_array($mimeType, [
            'text/plain', 'text/csv', 'application/csv',
            'text/markdown', 'application/vnd.ms-excel',
        ], true)) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file is not a supported plain-text document.',
            ]);
        }

        $raw = file_get_contents($realPath);

        if (! is_string($raw) || $raw === '' || str_contains($raw, "\0")) {
            throw ValidationException::withMessages([
                'file' => 'The document is empty or contains unsupported binary data.',
            ]);
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => 'Only valid UTF-8 text documents are supported.',
            ]);
        }

        // Strip an optional UTF-8 BOM; keep the validated text bytes unchanged.
        $text = str_starts_with($raw, "\xEF\xBB\xBF")
            ? substr($raw, 3)
            : $raw;
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? '';
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '' || ! mb_check_encoding($text, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => 'The document does not contain readable text.',
            ]);
        }

        return [$raw, $text, (string) $mimeType, $extension];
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
