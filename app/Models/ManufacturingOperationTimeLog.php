<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingOperationTimeLog extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'operation_id', 'operator_user_id',
        'started_at', 'ended_at', 'minutes', 'note', 'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'minutes' => 'decimal:4',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(ManufacturingProductionOrderOperation::class, 'operation_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }
}
