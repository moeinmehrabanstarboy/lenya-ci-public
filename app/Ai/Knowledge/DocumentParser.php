<?php

namespace App\Ai\Knowledge;

use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class DocumentParser
{
    /** @return array{pages: list<array{page_number: int, text: string, extraction_method: string, tables: array}>, metadata: array<string, mixed>} */
    public function parse(string $bytes, string $extension): array
    {
        $options = config('ai.document', []);
        $workerPath = realpath((string) ($options['worker_path'] ?? ''));
        $workerRoot = realpath(base_path('workers/document-intelligence'));

        if (! is_string($workerPath) || ! is_string($workerRoot) || ! is_file($workerPath)
            || ! str_starts_with($workerPath, $workerRoot.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The local document worker is missing or outside its approved directory.');
        }

        $containerRuntime = null;
        $containerName = null;

        if ((bool) ($options['sandbox_required'] ?? false)) {
            $runtime = (string) ($options['sandbox_runtime'] ?? 'docker');
            $image = trim((string) ($options['sandbox_image'] ?? ''));

            if (! in_array($runtime, ['docker', 'podman'], true)
                || $image === ''
                || ! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._\/:@-]{0,180}\z/', $image)) {
                throw ValidationException::withMessages([
                    'file' => 'Document parsing is disabled because its isolated worker image is not configured.',
                ]);
            }

            $containerRuntime = $runtime;
            $containerName = 'lenya-document-'.bin2hex(random_bytes(12));
            $command = [
                $runtime, 'run', '--pull=never', '--rm', '--interactive',
                '--name='.$containerName,
                '--network=none', '--read-only',
                '--tmpfs', '/tmp:rw,noexec,nosuid,size=64m',
                '--memory=1g', '--cpus=1', '--pids-limit=64',
                '--security-opt=no-new-privileges', '--cap-drop=ALL',
                '--user=65534:65534', $image,
            ];
        } else {
            $python = trim((string) ($options['python_binary'] ?? 'python'));
            if ($python === '') {
                throw new RuntimeException('The local document worker Python executable is not configured.');
            }
            $command = [$python, $workerPath];
        }

        $timeout = max(10, min(300, (int) ($options['timeout_seconds'] ?? 180)));
        $maxPages = max(1, min(100, (int) ($options['max_pages'] ?? 100)));
        $maxPixels = max(100_000, min(40_000_000, (int) ($options['max_image_pixels'] ?? 40_000_000)));

        try {
            $input = json_encode([
                'file_base64' => base64_encode($bytes),
                'extension' => $extension,
                'sha256' => hash('sha256', $bytes),
                'limits' => [
                    'max_file_bytes' => 5_242_880,
                    'max_pages' => $maxPages,
                    'max_image_pixels' => $maxPixels,
                    'ocr_page_timeout_seconds' => 15,
                    'tesseract_binary' => $containerRuntime !== null
                        ? 'tesseract'
                        : (string) ($options['tesseract_binary'] ?? 'tesseract'),
                ],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new RuntimeException('The document worker request could not be encoded.', previous: $exception);
        }

        $process = new Process($command, base_path(), null, $input, $timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException $exception) {
            if ($containerRuntime !== null && $containerName !== null) {
                try {
                    $stop = new Process(
                        [$containerRuntime, 'stop', '--time=1', $containerName],
                        base_path(),
                        null,
                        null,
                        5,
                    );
                    $stop->run();
                } catch (\Throwable) {
                    // A timed-out container may already have exited and removed itself.
                }
            }

            throw ValidationException::withMessages([
                'file' => 'Document processing exceeded its time limit. Try a smaller document.',
            ]);
        } catch (\Throwable $exception) {
            throw new RuntimeException('The local document worker could not be started.', previous: $exception);
        }

        $output = $process->getOutput();
        if (strlen($output) > 12_000_000) {
            throw ValidationException::withMessages([
                'file' => 'The extracted document content exceeds the allowed response size.',
            ]);
        }

        try {
            $result = json_decode($output, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The local document worker returned an invalid response.', previous: $exception);
        }

        if (! is_array($result) || ($result['ok'] ?? false) !== true) {
            $message = data_get($result, 'error.message');
            $safeMessage = is_string($message) && $message !== ''
                ? mb_substr($message, 0, 240, 'UTF-8')
                : 'The document could not be processed locally.';
            throw ValidationException::withMessages(['file' => $safeMessage]);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('The local document worker returned an inconsistent exit status.');
        }

        $pages = $result['pages'] ?? null;
        if (! is_array($pages) || $pages === [] || count($pages) > $maxPages) {
            throw new RuntimeException('The local document worker returned an invalid page collection.');
        }

        $normalizedPages = [];
        $totalCharacters = 0;
        $storedTableCharacters = 0;
        foreach ($pages as $index => $page) {
            if (! is_array($page)
                || ! is_int($page['page_number'] ?? null)
                || $page['page_number'] !== $index + 1
                || ! is_string($page['text'] ?? null)) {
                throw new RuntimeException('The local document worker returned an invalid page.');
            }

            $pageText = trim($page['text']);
            $totalCharacters += mb_strlen($pageText, 'UTF-8');
            if ($totalCharacters > 2_000_000) {
                throw ValidationException::withMessages([
                    'file' => 'The extracted document content exceeds the allowed text limit.',
                ]);
            }

            $method = $page['extraction_method'] ?? null;
            if (! in_array($method, ['pdf_text', 'pdf_ocr', 'image_ocr'], true)) {
                throw new RuntimeException('The local document worker returned an invalid extraction method.');
            }

            $tables = [];
            foreach (array_slice(is_array($page['tables'] ?? null) ? $page['tables'] : [], 0, 10) as $table) {
                if (! is_array($table)) {
                    continue;
                }
                $rows = [];
                foreach (array_slice($table, 0, 50) as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $cells = [];
                    foreach (array_slice($row, 0, 16) as $cell) {
                        if (! is_string($cell)) {
                            continue;
                        }
                        $cell = mb_substr($cell, 0, 300, 'UTF-8');
                        $storedTableCharacters += mb_strlen($cell, 'UTF-8');
                        if ($storedTableCharacters > 50_000) {
                            break 3;
                        }
                        $cells[] = $cell;
                    }
                    if ($cells !== []) {
                        $rows[] = $cells;
                    }
                }
                if (count($rows) >= 2) {
                    $tables[] = $rows;
                }
            }

            $normalizedPages[] = [
                'page_number' => $page['page_number'],
                'text' => $pageText,
                'extraction_method' => $method,
                'tables' => $tables,
            ];
        }

        $metadata = is_array($result['metadata'] ?? null) ? $result['metadata'] : [];

        return [
            'pages' => $normalizedPages,
            'metadata' => [
                'page_count' => count($normalizedPages),
                'ocr_pages' => max(0, min(count($normalizedPages), (int) ($metadata['ocr_pages'] ?? 0))),
                'table_count' => max(0, min(500, (int) ($metadata['table_count'] ?? 0))),
                'extraction_method' => in_array($metadata['extraction_method'] ?? null, ['pdf_text', 'pdf_ocr', 'image_ocr', 'mixed'], true)
                    ? $metadata['extraction_method']
                    : 'unknown',
                'character_count' => $totalCharacters,
            ],
        ];
    }
}
