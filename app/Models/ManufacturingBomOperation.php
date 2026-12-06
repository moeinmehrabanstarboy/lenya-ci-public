<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingBomOperation extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'bom_id', 'work_center_id', 'work_station_id',
        'sequence', 'name', 'standard_minutes', 'labor_rate', 'overhead_rate',
        'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'standard_minutes' => 'decimal:4',
            'labor_rate' => 'decimal:4',
            'overhead_rate' => 'decimal:4',
        ];
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ManufacturingBom::class, 'bom_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(ManufacturingWorkCenter::class, 'work_center_id');
    }

    public function workStation(): BelongsTo
    {
        return $this->belongsTo(ManufacturingWorkStation::class, 'work_station_id');
    }
}
