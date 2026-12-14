<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthExperimentVariant extends Model
{
    protected $table = 'growth_experiment_variants';

    protected $fillable = ['experiment_id', 'variant_key', 'name', 'content', 'allocation_basis_points'];

    protected function casts(): array
    {
        return ['content' => 'array', 'allocation_basis_points' => 'integer'];
    }

    public function experiment(): BelongsTo
    {
        return $this->belongsTo(GrowthExperiment::class, 'experiment_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(GrowthExperimentAssignment::class, 'variant_id');
    }
}
