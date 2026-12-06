<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingProductionOrderOperation extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'production_order_id', 'bom_operation_id',
        'work_center_id', 'work_station_id', 'sequence', 'name', 'status',
        'planned_minutes', 'actual_minutes', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'planned_minutes' => 'decimal:4',
            'actual_minutes' => 'decimal:4',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ManufacturingProductionOrder::class, 'production_order_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(ManufacturingWorkCenter::class, 'work_center_id');
    }

    public function workStation(): BelongsTo
    {
        return $this->belongsTo(ManufacturingWorkStation::class, 'work_station_id');
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(ManufacturingOperationTimeLog::class, 'operation_id');
    }
}
