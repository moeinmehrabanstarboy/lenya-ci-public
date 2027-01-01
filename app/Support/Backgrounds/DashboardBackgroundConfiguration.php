<?php

namespace App\Support\Backgrounds;

use App\Models\PlatformBackgroundSetting;
use Illuminate\Support\Facades\Schema;

final class DashboardBackgroundConfiguration
{
    private const DEFAULT_COLORS = ['#60a5fa', '#2dd4bf', '#a78bfa', '#e879f9'];

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'preset' => 'default',
            'colors' => self::DEFAULT_COLORS,
            'speed' => 0.16,
            'scale' => 1.12,
            'distortion' => 0.38,
            'swirl' => 0.12,
            'grainMixer' => 0.02,
            'grainOverlay' => 0.025,
            'offsetX' => 0.0,
            'offsetY' => 0.0,
            'rotation' => 0.0,
        ];
    }

    public static function presets(): array
    {
        return [
            'default' => self::DEFAULT_COLORS,
            'ink' => ['#0f172a', '#1e293b', '#334155', '#64748b'],
            'purple' => ['#241d9a', '#f75092', '#9f50d3', '#6d28d9'],
            'beach' => ['#f6d365', '#fda085', '#84fab0', '#8fd3f4'],
        ];
    }

    public static function current(): array
    {
        if (! Schema::hasTable('platform_background_settings')) {
            return self::defaults();
        }

        return self::normalize(
            PlatformBackgroundSetting::query()->orderByDesc('id')->first()?->configuration
        );
    }

    public static function normalize(mixed $configuration): array
    {
        $defaults = self::defaults();

        if (! is_array($configuration)) {
            return $defaults;
        }

        $colors = $configuration['colors'] ?? $defaults['colors'];
        $colors = is_array($colors)
            ? array_values(array_filter(
                array_slice($colors, 0, 6),
                static fn (mixed $color): bool => is_string($color)
                    && preg_match('/\A#[0-9a-fA-F]{6}\z/', $color) === 1,
            ))
            : $defaults['colors'];

        if (count($colors) < 2) {
            $colors = $defaults['colors'];
        }

        $preset = $configuration['preset'] ?? 'custom';
        if (! in_array($preset, ['default', 'ink', 'purple', 'beach', 'custom'], true)) {
            $preset = 'custom';
        }

        $enabled = filter_var(
            $configuration['enabled'] ?? $defaults['enabled'],
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE,
        );

        return [
            'enabled' => $enabled ?? $defaults['enabled'],
            'preset' => $preset,
            'colors' => $colors,
            'speed' => self::bounded($configuration['speed'] ?? null, $defaults['speed'], 0, 2),
            'scale' => self::bounded($configuration['scale'] ?? null, $defaults['scale'], 0.25, 3),
            'distortion' => self::bounded($configuration['distortion'] ?? null, $defaults['distortion'], 0, 1),
            'swirl' => self::bounded($configuration['swirl'] ?? null, $defaults['swirl'], 0, 1),
            'grainMixer' => self::bounded($configuration['grainMixer'] ?? null, $defaults['grainMixer'], 0, 1),
            'grainOverlay' => self::bounded($configuration['grainOverlay'] ?? null, $defaults['grainOverlay'], 0, 1),
            'offsetX' => self::bounded($configuration['offsetX'] ?? null, $defaults['offsetX'], -1, 1),
            'offsetY' => self::bounded($configuration['offsetY'] ?? null, $defaults['offsetY'], -1, 1),
            'rotation' => self::bounded($configuration['rotation'] ?? null, $defaults['rotation'], -360, 360),
        ];
    }

    private static function bounded(mixed $value, float $default, float $minimum, float $maximum): float
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return round(max($minimum, min($maximum, (float) $value)), 4);
    }
}
