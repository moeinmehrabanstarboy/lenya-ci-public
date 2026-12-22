<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountDeletionRequest extends Model
{
    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_NEEDS_RESOLUTION = 'needs_resolution';

    public const STATUS_APPROVED_FOR_DELETION = 'approved_for_deletion';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_COMPLETED = 'completed';

    /**
     * @return array<int, string>
     */
    public static function ownerVisibleStatuses(): array
    {
        return [
            self::STATUS_PENDING_REVIEW,
            self::STATUS_NEEDS_RESOLUTION,
            self::STATUS_APPROVED_FOR_DELETION,
            self::STATUS_REJECTED,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function deletionGateStatuses(): array
    {
        return [
            self::STATUS_PENDING_REVIEW,
            self::STATUS_NEEDS_RESOLUTION,
            self::STATUS_APPROVED_FOR_DELETION,
            self::STATUS_REJECTED,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function reviewableStatuses(): array
    {
        return [
            self::STATUS_PENDING_REVIEW,
            self::STATUS_NEEDS_RESOLUTION,
            self::STATUS_APPROVED_FOR_DELETION,
            self::STATUS_REJECTED,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function withdrawableStatuses(): array
    {
        return [
            self::STATUS_PENDING_REVIEW,
            self::STATUS_NEEDS_RESOLUTION,
            self::STATUS_APPROVED_FOR_DELETION,
        ];
    }

    protected $fillable = [
        'public_id',
        'user_id',
        'status',
        'reason_code',
        'requested_at',
        'withdrawn_at',
        'reviewed_at',
        'reviewed_by',
        'decision_code',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
