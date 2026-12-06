<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingWorkCenter extends Model
{
    use HasTenantScope;

    protected $fillable = ['tenant_id', 'workspace_id', 'branch_id', 'code', 'name', 'status'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(ManufacturingWorkStation::class, 'work_center_id');
    }
}
