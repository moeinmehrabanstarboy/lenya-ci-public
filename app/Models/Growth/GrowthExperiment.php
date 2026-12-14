<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthExperiment extends Model
{
    protected $table = 'growth_experiments';

    protected $fillable = [
        'name', 'slug', 'landing_page_id', 'goal_event', 'status',
        'traffic_allocation', 'starts_at', 'ends_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'traffic_allocation' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(GrowthLandingPage::class, 'landing_page_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(GrowthExperimentVariant::class, 'experiment_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(GrowthExperimentAssignment::class, 'experiment_id');
    }
}
