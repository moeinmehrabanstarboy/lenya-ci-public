<?php

namespace Tests\Integration\Ai;

use App\Ai\Voice\LocalVoiceProvider;
use RuntimeException;
use Tests\TestCase;

class LiveVoiceProviderTest extends TestCase
{
    public function test_real_persian_piper_and_faster_whisper_round_trip_is_measurable(): void
    {
        $baseUrl = rtrim((string) env('LIVE_VOICE_BASE_URL', 'http://127.0.0.1:8090'), '/');

        config([
            'ai_voice.allowed_hosts' => ['127.0.0.1'],
            'ai_voice.asr_endpoint' => $baseUrl.'/asr/transcribe',
            'ai_voice.tts_endpoint' => $baseUrl.'/tts/synthesize',
            'ai_voice.timeout' => 180,
            'ai_voice.connect_timeout' => 5,
            'ai_voice.max_audio_kilobytes' => 20480,
        ]);

        $provider = new LocalVoiceProvider;
        $phrases = [
            'سلام، حال شما چطور است؟',
            'لطفاً گزارش فروش امروز را آماده کن.',
            'موجودی انبار شعبه مرکزی را بررسی کن.',
        ];

        $totalErrors = 0;
        $totalReferenceWords = 0;
        $ttsDurations = [];
        $asrDurations = [];
        $transcripts = [];

        foreach ($phrases as $index => $phrase) {
            $ttsStartedAt = hrtime(true);
            $audio = $provider->synthesize($phrase);
            $ttsDurations[] = (hrtime(true) - $ttsStartedAt) / 1_000_000;

            $this->assertGreaterThan(44, strlen($audio));
            $this->assertSame('RIFF', substr($audio, 0, 4), 'The live TTS response is not a RIFF WAV file.');
            $this->assertSame('WAVE', substr($audio, 8, 4), 'The live TTS response has an invalid WAV header.');

            $path = tempnam(sys_get_temp_dir(), 'lenya-live-fa-');
            $this->assertNotFalse($path);

            try {
                file_put_contents($path, $audio);
                $asrStartedAt = hrtime(true);
                $result = $provider->transcribe($path, ['mime_type' => 'audio/wav']);
                $asrDurations[] = (hrtime(true) - $asrStartedAt) / 1_000_000;
            } finally {
                @unlink($path);
            }

            $transcript = trim((string) ($result['text'] ?? ''));
            $this->assertNotSame('', $transcript, 'Faster-Whisper returned an empty Persian transcript.');
            $this->assertSame('fa', $result['language'] ?? null);
            $this->assertSame('local', $result['provider'] ?? null);

            $reference = $this->normalizePersian($phrase);
            $hypothesis = $this->normalizePersian($transcript);
            $referenceWords = $reference === '' ? [] : preg_split('/\s+/u', $reference);
            $hypothesisWords = $hypothesis === '' ? [] : preg_split('/\s+/u', $hypothesis);
            $errors = $this->wordEditDistance($referenceWords ?: [], $hypothesisWords ?: []);

            $totalErrors += $errors;
            $totalReferenceWords += count($referenceWords ?: []);
            $transcripts[] = sprintf('%d:%s', $index + 1, $transcript);
        }

        $wordErrorRate = $totalReferenceWords > 0
            ? $totalErrors / $totalReferenceWords
            : 1.0;
        $averageTtsMs = array_sum($ttsDurations) / count($ttsDurations);
        $averageAsrMs = array_sum($asrDurations) / count($asrDurations);

        fwrite(STDOUT, sprintf(
            "\nLIVE_PERSIAN_VOICE asr_model=%s samples=%d wer=%.3f avg_tts_ms=%.0f avg_asr_ms=%.0f transcripts=%s\n",
            (string) env('AI_ASR_MODEL', 'small'),
            count($phrases),
            $wordErrorRate,
            $averageTtsMs,
            $averageAsrMs,
            implode(' | ', $transcripts),
        ));

        $this->assertLessThanOrEqual(
            0.55,
            $wordErrorRate,
            'The measured Persian ASR word-error rate exceeded 55% on the Piper-generated reference phrases.',
        );
    }

    private function normalizePersian(string $value): string
    {
        $value = strtr($value, [
            'ي' => 'ی',
            'ى' => 'ی',
            'ك' => 'ک',
            'ة' => 'ه',
            'ۀ' => 'ه',
            'ؤ' => 'و',
            'إ' => 'ا',
            'أ' => 'ا',
            'ـ' => '',
            "\u{200c}" => ' ',
            "\u{200f}" => '',
            "\u{200e}" => '',
        ]);

        $value = mb_strtolower($value, 'UTF-8');
        $value = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return trim($value);
    }

    /**
     * @param array<int, string> $reference
     * @param array<int, string> $hypothesis
     */
    private function wordEditDistance(array $reference, array $hypothesis): int
    {
        $previous = range(0, count($hypothesis));

        foreach ($reference as $row => $word) {
            $current = [$row + 1];

            foreach ($hypothesis as $column => $candidate) {
                $substitution = $previous[$column] + ($word === $candidate ? 0 : 1);
                $insertion = $current[$column] + 1;
                $deletion = $previous[$column + 1] + 1;
                $current[] = min($substitution, $insertion, $deletion);
            }

            $previous = $current;
        }

        return $previous[count($hypothesis)];
    }
}
