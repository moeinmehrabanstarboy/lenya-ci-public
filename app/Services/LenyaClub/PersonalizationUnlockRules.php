<?php

namespace App\Services\LenyaClub;

/**
 * Shared eligibility rules for non-consumptive assistant personalization.
 *
 * XP records activity progression. Spendable Lenya points remain in the
 * Platform Mission Points ledger and are consumed only by purchases such as
 * dashboard themes and reward redemption.
 */
final class PersonalizationUnlockRules
{
    public static function hasRequiredXp(int $totalXp, int $requiredXp): bool
    {
        return $totalXp >= max(0, $requiredXp);
    }
}
