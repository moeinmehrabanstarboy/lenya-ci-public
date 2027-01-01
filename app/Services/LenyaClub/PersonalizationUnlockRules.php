<?php

namespace App\Services\LenyaClub;

/**
 * Shared, non-consumptive XP thresholds for user personalization unlocks.
 *
 * Assistant figures and dashboard themes read the same cumulative Lenya Club
 * XP balance. Unlocking a cosmetic never debits XP, so one earned milestone
 * can unlock multiple eligible items.
 */
final class PersonalizationUnlockRules
{
    /**
     * @var array<string, int>
     */
    private const DASHBOARD_THEME_REQUIREMENTS = [
        'default' => 0,
        'ink' => 100,
        'purple' => 250,
        'beach' => 250,
        'aurora' => 500,
        'ember' => 1000,
    ];

    /**
     * @return array<string, int>
     */
    public static function dashboardThemeRequirements(): array
    {
        return self::DASHBOARD_THEME_REQUIREMENTS;
    }

    public static function hasRequiredXp(int $totalXp, int $requiredXp): bool
    {
        return $totalXp >= max(0, $requiredXp);
    }
}
