<?php

namespace App\Services\LenyaClub;

use InvalidArgumentException;

final class LenyaClubPosterRenderer
{
    public function render(array $data, string $templateKey, string $templateAccent): string
    {
        $sizes = [
            'portrait' => [1080, 1350],
            'square' => [1080, 1080],
            'story' => [1080, 1920],
        ];
        [$width, $height] = $sizes[$data['canvas_size'] ?? 'portrait']
            ?? throw new InvalidArgumentException('Unsupported poster canvas size.');

        $background = $this->color($data['background_color'] ?? '#FFFFFF');
        $foreground = $this->color($data['foreground_color'] ?? '#172554');
        $accent = $this->color($data['accent_color'] ?? $templateAccent);
        $brand = $this->escape((string) ($data['brand'] ?? 'LENYA'));
        $headline = $this->lines((string) ($data['headline'] ?? ''), 23, 3);
        $body = $this->lines((string) ($data['body'] ?? ''), 39, 8);
        $callToAction = $this->escape((string) ($data['call_to_action'] ?? 'بیشتر بدانید'));
        $templateLabel = match ($templateKey) {
            'campaign' => 'پیشنهاد ویژه',
            'announcement' => 'اطلاعیه',
            default => 'معرفی محصول',
        };

        $headlineY = (int) floor($height * 0.39);
        $headlineMarkup = $this->textLines($headline, 74, $headlineY, 1.22, $foreground, 'font-weight="700"');
        $bodyY = $headlineY + (count($headline) * 92) + 52;
        $bodyMarkup = $this->textLines($body, 32, $bodyY, 1.65, $foreground, 'opacity="0.82"');
        $ctaY = $height - 150;

        $decoration = match ($templateKey) {
            'campaign' => '<path d="M0 0 H1080 V260 Q760 390 0 220 Z" fill="'.$accent.'" opacity="0.14"/>',
            'announcement' => '<rect x="70" y="250" width="940" height="'.max(180, $height - 520).'" rx="52" fill="'.$accent.'" opacity="0.08"/>',
            default => '<circle cx="850" cy="320" r="230" fill="'.$accent.'" opacity="0.14"/><circle cx="1010" cy="220" r="92" fill="'.$accent.'" opacity="0.12"/>',
        };

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<rect width="100%" height="100%" fill="'.$background.'"/>'
            .$decoration
            .'<g font-family="Vazirmatn, Tahoma, sans-serif" direction="rtl">'
            .'<text x="980" y="118" text-anchor="end" font-size="28" font-weight="700" fill="'.$accent.'">'.$brand.'</text>'
            .'<rect x="800" y="165" width="180" height="5" rx="2.5" fill="'.$accent.'"/>'
            .'<text x="980" y="'.(int) floor($height * 0.29).'" text-anchor="end" font-size="25" fill="'.$accent.'" font-weight="600">'.$this->escape($templateLabel).'</text>'
            .$headlineMarkup
            .$bodyMarkup
            .'<rect x="100" y="'.$ctaY.'" width="880" height="82" rx="22" fill="'.$accent.'"/>'
            .'<text x="540" y="'.($ctaY + 53).'" text-anchor="middle" font-size="30" font-weight="700" fill="#FFFFFF">'.$callToAction.'</text>'
            .'<text x="980" y="'.($height - 58).'" text-anchor="end" font-size="18" fill="'.$foreground.'" opacity="0.55">طراحی‌شده با استودیوی پوستر Lenya</text>'
            .'</g></svg>';
    }

    private function color(string $value): string
    {
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) {
            throw new InvalidArgumentException('Invalid poster color.');
        }

        return strtoupper($value);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function lines(string $value, int $maxCharacters, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            while (mb_strlen($word) > $maxCharacters) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                $lines[] = mb_substr($word, 0, $maxCharacters);
                $word = mb_substr($word, $maxCharacters);
                if (count($lines) >= $maxLines) {
                    break 2;
                }
            }

            $candidate = $current === '' ? $word : $current.' '.$word;
            if (mb_strlen($candidate) > $maxCharacters) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }

            if (count($lines) >= $maxLines) {
                break;
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }

        return array_map($this->escape(...), array_slice($lines, 0, $maxLines));
    }

    private function textLines(array $lines, int $fontSize, int $startY, float $lineHeight, string $color, string $attributes = ''): string
    {
        $markup = '<text x="980" y="'.$startY.'" text-anchor="end" font-size="'.$fontSize.'" fill="'.$color.'" '.$attributes.'>';
        foreach ($lines as $index => $line) {
            $dy = $index === 0 ? '0' : (string) ($fontSize * $lineHeight);
            $markup .= '<tspan x="980" dy="'.$dy.'">'.$line.'</tspan>';
        }

        return $markup.'</text>';
    }
}
