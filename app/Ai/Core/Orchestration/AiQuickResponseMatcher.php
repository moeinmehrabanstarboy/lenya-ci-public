<?php

namespace App\\Ai\\Core\\Orchestration;

final class AiQuickResponseMatcher
{
    /**
     * Return a deterministic answer only for an exact, low-risk conversational
     * utterance. Operational, permission-sensitive and ambiguous requests must
     * continue through the regular orchestration pipeline.
     *
     * @return array{intent: string, text: string}|null
     */
    public function match(string $input): ?array
    {
        if (mb_strlen($input, 'UTF-8') > 120) {
            return null;
        }

        $normalized = mb_strtolower(trim($input), 'UTF-8');
        $normalized = str_replace(['ي', 'ك'], ['ی', 'ک'], $normalized);
        $normalized = preg_replace('/^[\\p{P}\\p{S}\\s]+|[\\p{P}\\p{S}\\s]+$/u', '', $normalized);
        $normalized = is_string($normalized)
            ? (preg_replace('/\\s+/u', ' ', $normalized) ?? '')
            : '';

        if ($normalized === '') {
            return null;
        }

        $responses = [
            'greeting' => [
                'pattern' => '/^(?:سلام(?: و درود)?|درود(?: بر شما)?|hi|hello|hey)$/iu',
                'text' => 'سلام! چطور می‌توانم کمکتان کنم؟',
            ],
            'time_greeting' => [
                'pattern' => '/^(?:صبح بخیر|روز بخیر|عصر بخیر|شب بخیر|good morning|good afternoon|good evening)$/iu',
                'text' => 'وقت شما هم بخیر! آماده‌ام کمک کنم.',
            ],
            'thanks' => [
                'pattern' => '/^(?:ممنونم?|خیلی ممنون|مرسی|سپاس(?:گزارم)?|متشکرم|دستت درد نکنه|thank you|thanks|thx)$/iu',
                'text' => 'خواهش می‌کنم! اگر کار دیگری دارید، بفرمایید.',
            ],
            'farewell' => [
                'pattern' => '/^(?:خداحافظ|خدا حافظ|فعلاً|فعلا|بدرود|خدانگهدار|خدا نگهدار|bye|goodbye)$/iu',
                'text' => 'خداحافظ! هر زمان به راهنمایی نیاز داشتید، پیام بدهید.',
            ],
            'wellbeing' => [
                'pattern' => '/^(?:خوبی|حالت چطوره|حالت چطور است|حال شما چطوره|حال شما چطور است|how are you)$/iu',
                'text' => 'ممنون، آماده‌ام در کارتان کمک کنم.',
            ],
            'identity' => [
                'pattern' => '/^(?:اسمت چیه|اسم تو چیه|اسم شما چیه|نامت چیست|نام شما چیست|تو کی هستی|شما کی هستید|خودتو معرفی کن|خودت را معرفی کن)$/iu',
                'text' => 'من فاکی هستم، دستیار هوشمند لنیا. می‌توانم در محدوده دسترسی شما راهنمایی کنم و کارهای مجاز را با تأیید شما پیش ببرم.',
            ],
        ];

        foreach ($responses as $intent => $response) {
            if (preg_match($response['pattern'], $normalized) === 1) {
                return [
                    'intent' => $intent,
                    'text' => $response['text'],
                ];
            }
        }

        return null;
    }
}
