<?php

namespace App\Ai\Knowledge;

final class AiTextSearch
{
    public function normalize(string $text): string
    {
        return str_replace(
            ['ك', 'ي', 'ى', "\u{0640}", "\u{200C}", "\u{200D}"],
            ['ک', 'ی', 'ی', '', '', ''],
            mb_strtolower($text, 'UTF-8'),
        );
    }

    /** @return list<string> */
    public function tokens(string $text, int $limit = 8): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', $this->normalize($text), $matches);

        return array_slice(array_values(array_unique($matches[0] ?? [])), 0, $limit);
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    public function hashes(array $tokens, int $tenantId, int $workspaceId): array
    {
        $applicationKey = (string) config('app.key');
        $indexKey = hash_hmac('sha256', 'lenya-ai-rag-index-v1', $applicationKey, true);

        return array_map(
            static fn (string $token): string => hash_hmac(
                'sha256',
                $tenantId.':'.$workspaceId.':'.$token,
                $indexKey,
            ),
            $tokens,
        );
    }

    /** @param list<string> $tokens */
    public function snippet(string $content, array $tokens, int $length = 360): string
    {
        $position = false;
        $lower = $this->normalize($content);

        foreach ($tokens as $token) {
            $found = mb_stripos($lower, $token, 0, 'UTF-8');

            if ($found !== false && ($position === false || $found < $position)) {
                $position = $found;
            }
        }

        $start = $position === false ? 0 : max(0, $position - 100);

        return trim(mb_substr($content, $start, $length, 'UTF-8'));
    }
}
