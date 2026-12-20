<?php

namespace App\Services\UserPreferences;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use JsonException;

final class UserPreferenceService
{
    public const PALETTES = [
        'default',
        'orange',
        'blue',
        'green',
        'red',
    ];

    /**
     * @var array<string, string>
     */
    private const DEFAULTS = [
        'palette' => 'default',
    ];

    /**
     * Return only the explicitly supported preferences for this account.
     *
     * @return array<string, string>
     */
    public function forUser(User $user): array
    {
        $preferences = self::DEFAULTS;

        if (! Schema::hasTable('user_preferences')) {
            return $preferences;
        }

        $stored = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->whereIn('preference_key', array_keys(self::DEFAULTS))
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

            if ($this->isValidPreference($key, $value)) {
                $preferences[$key] = $value;
            }
        }

        return $preferences;
    }

    /**
     * Persist a partial, allow-listed preference update for one user.
     *
     * @param  array<string, mixed>  $updates
     * @return array<string, string>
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

    private function isValidPreference(string $key, mixed $value): bool
    {
        return match ($key) {
            'palette' => is_string($value)
                && in_array($value, self::PALETTES, true),
            default => false,
        };
    }
}
