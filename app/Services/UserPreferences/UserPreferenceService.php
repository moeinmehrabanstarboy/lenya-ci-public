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
        'finance',
        'workspace',
        'admin',
        'general',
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

    /**
     * @var array<string, mixed>
     */
    private const DEFAULTS = [
        'palette' => 'default',
        'locale' => 'fa',
        'contextualHelpDismissed' => [],
        'onboardingChecklist' => [],
        'dashboardLayout' => [
            'order' => self::DASHBOARD_LAYOUT_WIDGETS,
            'hidden' => [],
        ],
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

            if (in_array($key, ['palette', 'locale'], true) && $this->isValidPreference($key, $value)) {
                $preferences[$key] = $value;

                continue;
            }

            if ($key === 'dashboard_layout' && $this->isValidDashboardLayout($value)) {
                $preferences['dashboardLayout'] = $value;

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
     * A layout is a complete permutation of the supported widget IDs plus a
     * subset of hideable widgets. Arbitrary component names are never accepted.
     *
     * @param  mixed  $value
     */
    private function isValidDashboardLayout(mixed $value): bool
    {
        if (
            ! is_array($value)
            || array_diff(array_keys($value), ['order', 'hidden']) !== []
            || ! array_key_exists('order', $value)
            || ! array_key_exists('hidden', $value)
        ) {
            return false;
        }

        $order = $value['order'];
        $hidden = $value['hidden'];

        if (
            ! is_array($order)
            || ! array_is_list($order)
            || count($order) !== count(self::DASHBOARD_LAYOUT_WIDGETS)
            || count(array_unique($order)) !== count(self::DASHBOARD_LAYOUT_WIDGETS)
            || array_diff($order, self::DASHBOARD_LAYOUT_WIDGETS) !== []
        ) {
            return false;
        }

        return is_array($hidden)
            && array_is_list($hidden)
            && count(array_unique($hidden)) === count($hidden)
            && array_diff($hidden, self::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS) === [];
    }

    private function isValidPreference(string $key, mixed $value): bool
    {
        return match ($key) {
            'palette' => is_string($value)
                && in_array($value, self::PALETTES, true),
            'locale' => is_string($value)
                && in_array($value, self::LOCALES, true),
            'dashboard_layout' => $this->isValidDashboardLayout($value),
            default => false,
        };
    }
}
