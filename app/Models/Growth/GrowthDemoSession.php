<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthDemoSession extends Model
{
    protected $table = 'growth_demo_sessions';

    protected $fillable = [
        'session_uuid', 'industry_id', 'actor_id', 'scenario_key', 'status',
        'input_payload', 'output_payload', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'output_payload' => 'array',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(GrowthIndustry::class, 'industry_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(GrowthDemoEvent::class, 'session_id');
    }
}
