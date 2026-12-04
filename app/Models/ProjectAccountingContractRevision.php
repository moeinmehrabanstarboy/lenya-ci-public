<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingContractRevision extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'contract_id', 'revision_number', 'contract_amount',
        'currency', 'advance_percent', 'retention_percent', 'guarantee_amount',
        'starts_on', 'ends_on', 'terms', 'change_summary', 'status',
        'idempotency_key', 'payload_hash', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'contract_amount' => 'decimal:4',
            'advance_percent' => 'decimal:4',
            'retention_percent' => 'decimal:4',
            'guarantee_amount' => 'decimal:4',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingContract::class, 'contract_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectAccountingContractMilestone::class, 'contract_revision_id')->orderBy('sequence');
    }
}
