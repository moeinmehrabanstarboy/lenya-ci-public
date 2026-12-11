<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthExperimentAssignment extends Model
{
    protected $table = 'growth_experiment_assignments';

    protected $fillable = ['experiment_id', 'variant_id', 'visitor_key', 'assigned_at'];

    protected function casts(): array
    {
        return ['assigned_at' => 'immutable_datetime'];
    }

    public function experiment(): BelongsTo
    {
        return $this->belongsTo(GrowthExperiment::class, 'experiment_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(GrowthExperimentVariant::class, 'variant_id');
    }
}
