<?php

namespace App\Support\Workspaces;

final class OrganizationBusinessType
{
    /** @var list<string> */
    private const CANONICAL = [
        'retail',
        'restaurant',
        'cafe',
        'gaming_center',
        'hotel',
        'guest_house',
    ];

    /** @var array<string, string> */
    private const LEGACY_ALIASES = [
        'gaming' => 'gaming_center',
        'game_net' => 'gaming_center',
        'game-net' => 'gaming_center',
        'گیم نت' => 'gaming_center',
        'گیم‌نت' => 'gaming_center',
        'hospitality' => 'hotel',
        'accommodation' => 'hotel',
        'lodging' => 'hotel',
        'resort' => 'hotel',
        'hotel_guesthouse' => 'hotel',
        'guesthouse' => 'guest_house',
        'هتل' => 'hotel',
        'اقامتگاه' => 'guest_house',
        'هتل و اقامتگاه' => 'hotel',
        'فروشگاه' => 'retail',
        'خرده‌فروشی' => 'retail',
        'رستوران' => 'restaurant',
        'کافه' => 'cafe',
    ];

    /**
     * Values accepted from existing integrations and older records.
     *
     * @return list<string>
     */
    public static function acceptedValues(): array
    {
        return array_values(array_unique([
            ...self::CANONICAL,
            ...array_keys(self::LEGACY_ALIASES),
        ]));
    }

    /**
     * Return the canonical key while keeping old persisted values readable.
     */
    public static function normalize(string $value): string
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');

        return self::LEGACY_ALIASES[$normalized] ?? $normalized;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'retail' => 'فروشگاه',
            'restaurant' => 'رستوران',
            'cafe' => 'کافه',
            'gaming_center' => 'گیم‌نت',
            'hotel' => 'هتل',
            'guest_house' => 'اقامتگاه',
        ];
    }
}
