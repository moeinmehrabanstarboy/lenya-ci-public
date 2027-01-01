<?php

namespace App\Services\PlatformAdmin;

use RuntimeException;

final class PlatformAdminAllowlistFile
{
    /**
     * Append a platform administrator ID while preserving existing IDs.
     *
     * The file lock covers both the read and write so simultaneous setup
     * processes cannot overwrite each other's allowlist changes.
     *
     * @param  list<int|string>  $configuredIds
     */
    public function append(int $userId, string $environmentFilePath, array $configuredIds = []): void
    {
        if ($userId < 1) {
            throw new RuntimeException('A valid platform administrator user ID is required.');
        }

        if (! is_file($environmentFilePath) || ! is_writable($environmentFilePath)) {
            throw new RuntimeException('The application environment file is missing or not writable.');
        }

        $file = fopen($environmentFilePath, 'r+');

        if ($file === false) {
            throw new RuntimeException('The application environment file could not be opened for update.');
        }

        try {
            if (! flock($file, LOCK_EX)) {
                throw new RuntimeException('The application environment file could not be locked for update.');
            }

            $contents = stream_get_contents($file);

            if (! is_string($contents)) {
                throw new RuntimeException('The application environment file could not be read.');
            }

            $pattern = '/^GROWTH_PLATFORM_ADMIN_IDS[ \t]*=[ \t]*(.*)$/m';
            $matchCount = preg_match_all($pattern, $contents, $matches);

            if ($matchCount === false || $matchCount > 1) {
                throw new RuntimeException('The GROWTH_PLATFORM_ADMIN_IDS setting is ambiguous; resolve duplicate entries before continuing.');
            }

            $ids = [];

            foreach ($configuredIds as $configuredId) {
                $candidate = trim((string) $configuredId);

                $validatedId = filter_var($candidate, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($candidate === '' || preg_match('/\A[1-9][0-9]*\z/', $candidate) !== 1 || $validatedId === false) {
                    throw new RuntimeException('The configured platform administrator allowlist contains an invalid or out-of-range ID.');
                }

                $ids[] = $validatedId;
            }

            if ($matchCount === 1) {
                $rawValue = trim($matches[1][0], " \t\n\r\0\x0B\"'");

                if ($rawValue !== '') {
                    foreach (explode(',', $rawValue) as $candidate) {
                        $candidate = trim($candidate);

                        if ($candidate === '') {
                            throw new RuntimeException('GROWTH_PLATFORM_ADMIN_IDS contains an empty entry; no changes were written.');
                        }

                        if (preg_match('/\A[1-9][0-9]*\z/', $candidate) !== 1) {
                            throw new RuntimeException('GROWTH_PLATFORM_ADMIN_IDS contains a non-numeric entry; no changes were written.');
                        }

                        $validatedId = filter_var($candidate, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                        if ($validatedId === false) {
                            throw new RuntimeException('GROWTH_PLATFORM_ADMIN_IDS contains an out-of-range ID; no changes were written.');
                        }

                        $ids[] = $validatedId;
                    }
                }
            }

            $ids[] = $userId;
            $ids = array_values(array_unique($ids));
            $replacement = 'GROWTH_PLATFORM_ADMIN_IDS="' . implode(',', $ids) . '"';

            if ($matchCount === 1) {
                $updated = preg_replace($pattern, $replacement, $contents, 1, $replacements);

                if (! is_string($updated) || $replacements !== 1) {
                    throw new RuntimeException('The platform administrator allowlist could not be updated.');
                }
            } else {
                $updated = ($contents === '' ? '' : rtrim($contents) . PHP_EOL)
                    . $replacement . PHP_EOL;
            }

            if (! rewind($file) || ! ftruncate($file, 0)) {
                $restored = $this->restoreOriginalContents($file, $contents);

                throw new RuntimeException($restored
                    ? 'The platform administrator allowlist could not be prepared for writing; original contents were restored.'
                    : 'The platform administrator allowlist could not be prepared for writing or safely restored.');
            }

            $written = 0;
            $length = strlen($updated);

            while ($written < $length) {
                $result = fwrite($file, substr($updated, $written));

                if ($result === false || $result === 0) {
                    $restored = $this->restoreOriginalContents($file, $contents);

                    throw new RuntimeException($restored
                        ? 'The platform administrator allowlist could not be saved; original contents were restored.'
                        : 'The platform administrator allowlist could not be saved or safely restored.');
                }

                $written += $result;
            }

            if (! fflush($file)) {
                $restored = $this->restoreOriginalContents($file, $contents);

                throw new RuntimeException($restored
                    ? 'The platform administrator allowlist could not be flushed; original contents were restored.'
                    : 'The platform administrator allowlist could not be flushed or safely restored.');
            }
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /**
     * Restore the exact previous file contents after a failed update.
     *
     * @param  resource  $file
     */
    private function restoreOriginalContents($file, string $contents): bool
    {
        if (! rewind($file) || ! ftruncate($file, 0)) {
            return false;
        }

        $written = 0;
        $length = strlen($contents);

        while ($written < $length) {
            $result = fwrite($file, substr($contents, $written));

            if ($result === false || $result === 0) {
                return false;
            }

            $written += $result;
        }

        return fflush($file);
    }
}
