<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingContract extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'project_id', 'counterparty_party_id',
        'contract_number', 'contract_type', 'status', 'idempotency_key', 'payload_hash', 'created_by',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingProject::class, 'project_id');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(OperationsParty::class, 'counterparty_party_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ProjectAccountingContractRevision::class, 'contract_id')->orderByDesc('revision_number');
    }

    public function valuations(): HasMany
    {
        return $this->hasMany(ProjectAccountingValuation::class, 'contract_id');
    }
}
