<?php

namespace App\Services\PlatformAdmin;

use RuntimeException;

final class PlatformAdminAllowlistFile
{
    /**
     * Append a platform administrator ID while preserving existing IDs.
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

        $contents = file_get_contents($environmentFilePath);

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

            if ($candidate !== '' && preg_match('/\A[1-9][0-9]*\z/', $candidate) === 1) {
                $ids[] = (int) $candidate;
            }
        }

        if ($matchCount === 1) {
            $rawValue = trim($matches[1][0], " \t\n\r\0\x0B\"'");

            if ($rawValue !== '') {
                foreach (explode(',', $rawValue) as $candidate) {
                    $candidate = trim($candidate);

                    if ($candidate === '') {
                        continue;
                    }

                    if (preg_match('/\A[1-9][0-9]*\z/', $candidate) !== 1) {
                        throw new RuntimeException('GROWTH_PLATFORM_ADMIN_IDS contains a non-numeric entry; no changes were written.');
                    }

                    $ids[] = (int) $candidate;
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

        if (file_put_contents($environmentFilePath, $updated, LOCK_EX) !== strlen($updated)) {
            throw new RuntimeException('The platform administrator allowlist could not be saved.');
        }
    }
}
