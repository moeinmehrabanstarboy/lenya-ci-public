<?php

namespace App\Services\UserPreferences;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use JsonException;

final class UserPreferenceService
{
    public const LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'];

    public const DENSITIES = ['comfortable', 'compact'];

    public const PALETTES = [
        'default',
        'orange',
        'blue',
        'green',
        'red',
    ];

    public const CONTEXTUAL_HELP_GUIDES = [
        'dashboard',
        'appearance',
        'assistant',
        'account',
        'finance',
        'gaming',
        'hospitality',
        'manufacturing',
        'operations',
        'purchasing',
        'cash-register',
        'pos',
        'procurement',
        'restaurant',
        'store',
        'workspace',
        'admin',
        'general',
        'notifications',
        'announcements',
    ];

    public const ONBOARDING_STEPS = [
        'profile',
        'appearance',
        'workspace',
        'learning',
    ];

    public const DASHBOARD_LAYOUT_WIDGETS = [
        'profile-card',
        'activity-calendar',
        'onboarding-checklist',
        'most-active-workspaces',
        'dashboard-insights',
        'quick-access',
    ];

    public const DASHBOARD_LAYOUT_HIDEABLE_WIDGETS = [
        'activity-calendar',
        'onboarding-checklist',
        'most-active-workspaces',
        'dashboard-insights',
        'quick-access',
    ];

    public const DASHBOARD_LAYOUT_MAX_PROFILES = 5;

    public const NAVIGATION_MAX_PINNED = 12;

    public const NAVIGATION_MAX_RECENT = 8;

    public const NAVIGATION_MAX_USAGE_KEYS = 40;

    public const NOTIFICATION_PREFERENCE_CATEGORIES = ['product', 'workspace', 'billing'];

    /**
     * @var array<string, mixed>
     */
    private const DEFAULTS = [
        'palette' => 'default',
        'locale' => 'fa',
        'density' => 'comfortable',
        'contextualHelpDismissed' => [],
        'onboardingChecklist' => [],
        'dashboardLayout' => [
            'activeProfileId' => 'default',
            'profiles' => [
                [
                    'id' => 'default',
                    'name' => 'Default',
                    'order' => self::DASHBOARD_LAYOUT_WIDGETS,
                    'hidden' => [],
                    'spans' => [],
                ],
            ],
        ],
        'navigation' => [
            'pinned' => [],
            'recent' => [],
            'usage' => [],
        ],
        'notificationPreferences' => ['product' => true, 'workspace' => true, 'billing' => true],
    ];

    /**
     * Return only the explicitly supported preferences for this account.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $preferences = self::DEFAULTS;

        if (! Schema::hasTable('user_preferences')) {
            return $preferences;
        }

        $stored = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->get(['preference_key', 'value']);

        foreach ($stored as $record) {
            $key = (string) $record->preference_key;

            try {
                $value = json_decode(
                    (string) $record->value,
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );
            } catch (JsonException) {
                continue;
            }

            if (in_array($key, ['palette', 'locale', 'density'], true) && $this->isValidPreference($key, $value)) {
                $preferences[$key] = $value;

                continue;
            }

            if ($key === 'dashboard_layout' && $this->isValidDashboardLayout($value)) {
                $preferences['dashboardLayout'] = $value;

                continue;
            }

            if ($key === 'navigation' && $this->isValidNavigationPreference($value)) {
                $preferences['navigation'] = $value;

                continue;
            }

            if ($key === 'notification_preferences' && $this->isValidNotificationPreferences($value)) {
                $preferences['notificationPreferences'] = $value;

                continue;
            }

            $onboardingPrefix = 'onboarding_checklist.';
            if (str_starts_with($key, $onboardingPrefix)) {
                $stepId = substr($key, strlen($onboardingPrefix));

                if (
                    in_array($stepId, self::ONBOARDING_STEPS, true)
                    && in_array($value, ['completed', 'skipped'], true)
                ) {
                    $preferences['onboardingChecklist'][$stepId] = $value;
                }
            }

            $helpPrefix = 'contextual_help_dismissed.';
            if (
                str_starts_with($key, $helpPrefix)
                && $value === true
            ) {
                $guideId = substr($key, strlen($helpPrefix));

                if (in_array($guideId, self::CONTEXTUAL_HELP_GUIDES, true)) {
                    $preferences['contextualHelpDismissed'][] = $guideId;
                }
            }
        }

        sort($preferences['contextualHelpDismissed']);

        return $preferences;
    }

    /**
     * Persist a partial, allow-listed preference update for one user.
     *
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function update(User $user, array $updates): array
    {
        if ($updates === []) {
            return $this->forUser($user);
        }

        $now = now();
        $rows = [];

        foreach ($updates as $key => $value) {
            if (! $this->isValidPreference($key, $value)) {
                throw new InvalidArgumentException('Unsupported user preference.');
            }

            $rows[] = [
                'user_id' => $user->getKey(),
                'preference_key' => $key,
                'value' => json_encode($value, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('user_preferences')->upsert(
            $rows,
            ['user_id', 'preference_key'],
            ['value', 'updated_at'],
        );

        return $this->forUser($user);
    }

    /**
     * Persist dismissal independently per guide to avoid overwriting another
     * tab's progress when multiple contextual guides are updated together.
     *
     * @return array<string, mixed>
     */
    public function setContextualHelpDismissed(
        User $user,
        string $guideId,
        bool $dismissed,
    ): array {
        if (! in_array($guideId, self::CONTEXTUAL_HELP_GUIDES, true)) {
            throw new InvalidArgumentException('Unsupported contextual help guide.');
        }

        $preferenceKey = 'contextual_help_dismissed.'.$guideId;

        if ($dismissed) {
            $now = now();

            DB::table('user_preferences')->upsert(
                [[
                    'user_id' => $user->getKey(),
                    'preference_key' => $preferenceKey,
                    'value' => json_encode(true, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['user_id', 'preference_key'],
                ['value', 'updated_at'],
            );
        } else {
            DB::table('user_preferences')
                ->where('user_id', $user->getKey())
                ->where('preference_key', $preferenceKey)
                ->delete();
        }

        return $this->forUser($user);
    }

    /**
     * Persist each onboarding step independently so concurrent tabs cannot
     * overwrite progress for another step.
     *
     * @return array<string, mixed>
     */
    public function setOnboardingStepState(
        User $user,
        string $stepId,
        string $state,
    ): array {
        if (! in_array($stepId, self::ONBOARDING_STEPS, true)) {
            throw new InvalidArgumentException('Unsupported onboarding step.');
        }

        if (! in_array($state, ['completed', 'skipped', 'pending'], true)) {
            throw new InvalidArgumentException('Unsupported onboarding state.');
        }

        $preferenceKey = 'onboarding_checklist.'.$stepId;

        if ($state === 'pending') {
            DB::table('user_preferences')
                ->where('user_id', $user->getKey())
                ->where('preference_key', $preferenceKey)
                ->delete();

            return $this->forUser($user);
        }

        $now = now();

        DB::table('user_preferences')->upsert(
            [[
                'user_id' => $user->getKey(),
                'preference_key' => $preferenceKey,
                'value' => json_encode($state, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'preference_key'],
            ['value', 'updated_at'],
        );

        return $this->forUser($user);
    }



    /**
     * Validate a shortcut as an internal path only; external URLs, fragments,
     * query strings and traversal segments are never persisted.
     */
    public function isAllowedNavigationHref(mixed $href): bool
    {
        if (
            ! is_string($href)
            || strlen($href) > 256
            || ! str_starts_with($href, '/')
            || str_starts_with($href, '//')
            || str_contains($href, '?')
            || str_contains($href, '#')
            || str_contains($href, '%')
            || preg_match('~^/(?!/)[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $href) !== 1
            || preg_match('~(?:^|/)\\.{1,2}(?:/|$)~', $href) === 1
        ) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function setNavigationShortcutPinned(
        User $user,
        string $href,
        bool $pinned,
    ): array {
        if (! $this->isAllowedNavigationHref($href)) {
            throw new InvalidArgumentException('Unsupported navigation shortcut.');
        }

        return $this->mutateNavigationPreference($user, function (array $navigation) use ($href, $pinned): array {
            $items = array_values(array_filter(
                $navigation['pinned'],
                static fn (string $item): bool => $item !== $href,
            ));

            if ($pinned) {
                if (count($items) >= self::NAVIGATION_MAX_PINNED) {
                    throw new InvalidArgumentException('The pinned shortcut limit has been reached.');
                }

                array_unshift($items, $href);
            }

            $navigation['pinned'] = $items;

            return $navigation;
        });
    }

    /**
     * Record a successful shortcut navigation and keep a small recency/usage
     * index. Call only after the client has confirmed the destination is allowed.
     *
     * @return array<string, mixed>
     */
    public function recordNavigationShortcutUse(User $user, string $href): array
    {
        if (! $this->isAllowedNavigationHref($href)) {
            throw new InvalidArgumentException('Unsupported navigation shortcut.');
        }

        return $this->mutateNavigationPreference($user, function (array $navigation) use ($href): array {
            $navigation['recent'] = array_values(array_filter(
                $navigation['recent'],
                static fn (string $item): bool => $item !== $href,
            ));
            array_unshift($navigation['recent'], $href);
            $navigation['recent'] = array_slice(
                $navigation['recent'],
                0,
                self::NAVIGATION_MAX_RECENT,
            );

            $navigation['usage'][$href] = min(
                1000000,
                (int) ($navigation['usage'][$href] ?? 0) + 1,
            );

            if (count($navigation['usage']) > self::NAVIGATION_MAX_USAGE_KEYS) {
                arsort($navigation['usage'], SORT_NUMERIC);
                $navigation['usage'] = array_slice(
                    $navigation['usage'],
                    0,
                    self::NAVIGATION_MAX_USAGE_KEYS,
                    true,
                );
            }

            return $navigation;
        });
    }

    /**
     * Serialize read/modify/write updates for this account so concurrent tabs
     * do not overwrite another pin or recent-navigation event.
     *
     * @param  callable(array{pinned: list<string>, recent: list<string>, usage: array<string, int>}): array{pinned: list<string>, recent: list<string>, usage: array<string, int>}  $mutator
     * @return array<string, mixed>
     */
    private function mutateNavigationPreference(User $user, callable $mutator): array
    {
        return DB::transaction(function () use ($user, $mutator): array {
            DB::table('users')
                ->where('id', $user->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $navigation = $this->forUser($user)['navigation'];
            $next = $mutator($navigation);

            if (! $this->isValidNavigationPreference($next)) {
                throw new InvalidArgumentException('Invalid navigation preference state.');
            }

            return $this->update($user, ['navigation' => $next]);
        });
    }

    private function isValidNavigationPreference(mixed $value): bool
    {
        if (
            ! is_array($value)
            || array_diff(array_keys($value), ['pinned', 'recent', 'usage']) !== []
            || ! is_array($value['pinned'] ?? null)
            || ! array_is_list($value['pinned'])
            || count($value['pinned']) > self::NAVIGATION_MAX_PINNED
            || ! is_array($value['recent'] ?? null)
            || ! array_is_list($value['recent'])
            || count($value['recent']) > self::NAVIGATION_MAX_RECENT
            || ! is_array($value['usage'] ?? null)
            || count($value['usage']) > self::NAVIGATION_MAX_USAGE_KEYS
        ) {
            return false;
        }

        foreach (['pinned', 'recent'] as $listKey) {
            $items = $value[$listKey];
            foreach ($items as $href) {
                if (! $this->isAllowedNavigationHref($href)) {
                    return false;
                }
            }

            if (count(array_unique($items)) !== count($items)) {
                return false;
            }
        }

        foreach ($value['usage'] as $href => $count) {
            if (
                ! $this->isAllowedNavigationHref((string) $href)
                || ! is_int($count)
                || $count < 1
                || $count > 1000000
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Only a bounded set of named layouts and allow-listed widgets can be saved.
     *
     * @param  mixed  $value
     */
    private function isValidDashboardLayout(mixed $value): bool
    {
        if (
            ! is_array($value)
            || array_diff(array_keys($value), ['activeProfileId', 'profiles']) !== []
            || ! is_string($value['activeProfileId'] ?? null)
            || ! is_array($value['profiles'] ?? null)
            || ! array_is_list($value['profiles'])
            || count($value['profiles']) < 1
            || count($value['profiles']) > self::DASHBOARD_LAYOUT_MAX_PROFILES
        ) {
            return false;
        }

        $profileIds = [];
        $hasDefaultProfile = false;

        foreach ($value['profiles'] as $profile) {
            if (
                ! is_array($profile)
                || array_diff(array_keys($profile), ['id', 'name', 'order', 'hidden', 'spans']) !== []
            ) {
                return false;
            }

            $id = $profile['id'] ?? null;
            $name = $profile['name'] ?? null;
            $order = $profile['order'] ?? null;
            $hidden = $profile['hidden'] ?? null;
            $spans = $profile['spans'] ?? [];

            if (
                ! is_string($id)
                || ($id !== 'default' && preg_match('/^profile-[a-z0-9-]{1,40}$/D', $id) !== 1)
                || in_array($id, $profileIds, true)
                || ! is_string($name)
                || trim($name) === ''
                || mb_strlen($name) > 32
                || ($id === 'default' && $name !== 'Default')
            ) {
                return false;
            }

            if (
                ! is_array($order)
                || ! array_is_list($order)
                || count($order) !== count(self::DASHBOARD_LAYOUT_WIDGETS)
            ) {
                return false;
            }

            foreach ($order as $widgetId) {
                if (! is_string($widgetId) || ! in_array($widgetId, self::DASHBOARD_LAYOUT_WIDGETS, true)) {
                    return false;
                }
            }

            if (count(array_unique($order)) !== count(self::DASHBOARD_LAYOUT_WIDGETS)) {
                return false;
            }

            if (
                ! is_array($hidden)
                || ! array_is_list($hidden)
                || count($hidden) > count(self::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS)
            ) {
                return false;
            }

            foreach ($hidden as $widgetId) {
                if (! is_string($widgetId) || ! in_array($widgetId, self::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS, true)) {
                    return false;
                }
            }

            if (count(array_unique($hidden)) !== count($hidden)) {
                return false;
            }

            if (
                ! is_array($spans)
                || count($spans) > count(self::DASHBOARD_LAYOUT_WIDGETS)
                || ($spans !== [] && array_is_list($spans))
            ) {
                return false;
            }

            foreach ($spans as $widgetId => $span) {
                if (
                    ! is_string($widgetId)
                    || ! in_array($widgetId, self::DASHBOARD_LAYOUT_WIDGETS, true)
                    || ! in_array($span, ['half', 'full'], true)
                ) {
                    return false;
                }
            }

            $profileIds[] = $id;
            $hasDefaultProfile = $hasDefaultProfile || $id === 'default';
        }

        return $hasDefaultProfile
            && in_array($value['activeProfileId'], $profileIds, true);
    }

    private function isValidNotificationPreferences(mixed $value): bool
    {
        if (! is_array($value)
            || count($value) !== count(self::NOTIFICATION_PREFERENCE_CATEGORIES)
            || array_diff(array_keys($value), self::NOTIFICATION_PREFERENCE_CATEGORIES) !== []) {
            return false;
        }

        foreach (self::NOTIFICATION_PREFERENCE_CATEGORIES as $category) {
            if (! array_key_exists($category, $value) || ! is_bool($value[$category])) return false;
        }

        return true;
    }

    private function isValidPreference(string $key, mixed $value): bool
    {
        return match ($key) {
            'palette' => is_string($value)
                && in_array($value, self::PALETTES, true),
            'locale' => is_string($value)
                && in_array($value, self::LOCALES, true),
            'density' => is_string($value)
                && in_array($value, self::DENSITIES, true),
            'dashboard_layout' => $this->isValidDashboardLayout($value),
            'navigation' => $this->isValidNavigationPreference($value),
            'notification_preferences' => $this->isValidNotificationPreferences($value),
            default => false,
        };
    }
}
