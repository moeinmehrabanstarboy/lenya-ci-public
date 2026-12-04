<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingWorkStation extends Model
{
    use HasTenantScope;

    protected $fillable = ['tenant_id', 'workspace_id', 'work_center_id', 'code', 'name', 'status'];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(ManufacturingWorkCenter::class, 'work_center_id');
    }
}
