<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMissionProgress extends Model
{
    protected $fillable = [
        'user_id', 'platform_mission_id', 'period_key', 'progress_value', 'target_value',
        'status', 'evidence_text', 'evidence_path', 'evidence_original_name',
        'evidence_mime_type', 'evidence_size_bytes', 'evidence_consent_at',
        'evidence_consent_version', 'evidence_retention_until', 'evidence_purged_at',
        'reviewer_id', 'review_note', 'submitted_at', 'reviewed_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'progress_value' => 'integer',
            'target_value' => 'integer',
            'evidence_size_bytes' => 'integer',
            'evidence_consent_at' => 'immutable_datetime',
            'evidence_retention_until' => 'immutable_datetime',
            'evidence_purged_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(PlatformMission::class, 'platform_mission_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
