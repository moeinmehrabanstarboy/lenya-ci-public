<?php

namespace App\Services\Backgrounds;

use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Support\Backgrounds\DashboardBackgroundConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use JsonException;

final class DashboardThemeService
{
    private const THEMES = [
        'default' => [
            'cost' => 0,
            'tier' => 'free',
            'colors' => ['#60a5fa', '#2dd4bf', '#a78bfa', '#e879f9'],
        ],
        'ink' => [
            'cost' => 100,
            'tier' => 'bronze',
            'colors' => ['#0f172a', '#1e293b', '#334155', '#64748b'],
        ],
        'purple' => [
            'cost' => 250,
            'tier' => 'silver',
            'colors' => ['#241d9a', '#f75092', '#9f50d3', '#6d28d9'],
        ],
        'beach' => [
            'cost' => 250,
            'tier' => 'silver',
            'colors' => ['#f6d365', '#fda085', '#84fab0', '#8fd3f4'],
        ],
        'aurora' => [
            'cost' => 500,
            'tier' => 'gold',
            'colors' => ['#0f766e', '#22d3ee', '#818cf8', '#a3e635'],
        ],
        'ember' => [
            'cost' => 1000,
            'tier' => 'diamond',
            'colors' => ['#7c2d12', '#ea580c', '#f59e0b', '#fda4af'],
        ],
    ];

    public function __construct(
        private readonly PointsLedgerService $points,
    ) {}

    /** @return list<string> */
    public static function themeKeys(): array
    {
        return array_keys(self::THEMES);
    }

    /**
     * A small, allow-listed catalog. Theme configurations are product-owned;
     * individual users can unlock and select them without admin intervention.
     *
     * @return array<string, mixed>
     */
    public function storeFor(User $user): array
    {
        $preferences = $this->readPreferences($user);
        $balance = Schema::hasTable('user_points_ledger')
            ? $this->points->balance($user)
            : 0;
        $defaultColors = DashboardBackgroundConfiguration::current()['colors'];
        $selected = $preferences['selected'];

        return [
            'balance' => $balance,
            'selected' => $selected,
            'unlocked' => $preferences['unlocked'],
            'themes' => collect(self::THEMES)->map(
                static fn (array $theme, string $key): array => [
                    'id' => $key,
                    'nameKey' => 'dashboardTheme.theme.'.$key,
                    'tier' => $theme['tier'],
                    'cost' => $theme['cost'],
                    'colors' => $key === 'default' ? $defaultColors : $theme['colors'],
                    'unlocked' => in_array($key, $preferences['unlocked'], true),
                    'selected' => $selected === $key,
                ],
            )->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function configurationFor(User $user): array
    {
        $selected = $this->readPreferences($user)['selected'];
        $theme = self::THEMES[$selected] ?? self::THEMES['default'];
        // Keep platform-wide shader/performance defaults for every account.
        // A selected personal theme overrides only the palette, not the
        // administrator's global enable/disable and rendering safeguards.
        $settings = DashboardBackgroundConfiguration::current();

        if ($selected === 'default') {
            return $settings;
        }

        $settings['preset'] = in_array($selected, ['ink', 'purple', 'beach'], true)
            ? $selected
            : 'custom';
        $settings['colors'] = $theme['colors'];

        return $settings;
    }

    /**
     * Unlock and debit points atomically. The immutable points ledger and the
     * per-user unlock preference commit or roll back together.
     *
     * @return array<string, mixed>
     */
    public function unlock(User $user, string $themeKey): array
    {
        $theme = self::THEMES[$themeKey] ?? null;
        if ($theme === null) {
            throw ValidationException::withMessages([
                'theme' => 'پوسته انتخاب‌شده معتبر نیست.',
            ]);
        }

        if (! Schema::hasTable('user_points_ledger') || ! Schema::hasTable('user_preferences')) {
            abort(503, 'Personal theme storage is not available until required migrations are applied.');
        }

        DB::transaction(function () use ($user, $themeKey, $theme): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $preferences = $this->readPreferences($lockedUser);

            if (in_array($themeKey, $preferences['unlocked'], true)) {
                return;
            }

            if ((int) $theme['cost'] > 0) {
                $this->points->debit(
                    $lockedUser,
                    (int) $theme['cost'],
                    'بازکردن پوسته داشبورد: '.$themeKey,
                    'dashboard-theme-unlock:'.$themeKey,
                    'dashboard_theme',
                    null,
                    null,
                    'dashboard_theme_unlock',
                    ['theme_id' => $themeKey, 'tier' => $theme['tier']],
                );
            }

            $unlocked = array_values(array_unique([
                ...$preferences['unlocked'],
                $themeKey,
            ]));
            $this->writePreference($lockedUser, 'dashboard_themes_unlocked', $unlocked);
        }, 3);

        return $this->storeFor($user->fresh());
    }

    /**
     * Selecting a previously unlocked theme is free and does not change points.
     *
     * @return array<string, mixed>
     */
    public function select(User $user, string $themeKey): array
    {
        if (! array_key_exists($themeKey, self::THEMES)) {
            throw ValidationException::withMessages([
                'theme' => 'پوسته انتخاب‌شده معتبر نیست.',
            ]);
        }

        DB::transaction(function () use ($user, $themeKey): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $preferences = $this->readPreferences($lockedUser);

            if (! in_array($themeKey, $preferences['unlocked'], true)) {
                throw ValidationException::withMessages([
                    'theme' => 'برای انتخاب این پوسته ابتدا باید آن را با امتیاز باز کنید.',
                ]);
            }

            $this->writePreference($lockedUser, 'dashboard_theme', $themeKey);
        }, 3);

        return $this->storeFor($user->fresh());
    }

    /**
     * @return array{selected: string, unlocked: list<string>}
     */
    private function readPreferences(User $user): array
    {
        if (! Schema::hasTable('user_preferences')) {
            return ['selected' => 'default', 'unlocked' => ['default']];
        }

        $rows = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->whereIn('preference_key', ['dashboard_theme', 'dashboard_themes_unlocked'])
            ->get(['preference_key', 'value'])
            ->keyBy('preference_key');

        try {
            $selected = isset($rows['dashboard_theme'])
                ? json_decode((string) $rows['dashboard_theme']->value, true, 512, JSON_THROW_ON_ERROR)
                : 'default';
            $unlockedValue = isset($rows['dashboard_themes_unlocked'])
                ? json_decode((string) $rows['dashboard_themes_unlocked']->value, true, 512, JSON_THROW_ON_ERROR)
                : ['default'];
        } catch (JsonException) {
            $selected = 'default';
            $unlockedValue = ['default'];
        }

        $unlocked = is_array($unlockedValue)
            ? array_values(array_unique(array_filter(
                $unlockedValue,
                static fn (mixed $key): bool => is_string($key) && array_key_exists($key, self::THEMES),
            )))
            : ['default'];
        if (! in_array('default', $unlocked, true)) {
            $unlocked[] = 'default';
        }

        if (! is_string($selected) || ! array_key_exists($selected, self::THEMES)
            || ! in_array($selected, $unlocked, true)) {
            $selected = 'default';
        }

        return ['selected' => $selected, 'unlocked' => $unlocked];
    }

    private function writePreference(User $user, string $key, mixed $value): void
    {
        if (! Schema::hasTable('user_preferences')) {
            abort(503, 'User preferences are not available until migrations are applied.');
        }

        $now = now();
        DB::table('user_preferences')->upsert(
            [[
                'user_id' => $user->getKey(),
                'preference_key' => $key,
                'value' => json_encode($value, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'preference_key'],
            ['value', 'updated_at'],
        );
    }
}
