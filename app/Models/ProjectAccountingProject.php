<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingProject extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'client_party_id', 'contractor_party_id',
        'cost_center_id', 'code', 'title', 'location', 'starts_on', 'ends_on',
        'budget_amount', 'currency', 'status', 'idempotency_key', 'payload_hash', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'budget_amount' => 'decimal:4',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(OperationsParty::class, 'client_party_id');
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(OperationsParty::class, 'contractor_party_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(ProjectAccountingContract::class, 'project_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProjectAccountingStage::class, 'project_id');
    }

    public function progressReports(): HasMany
    {
        return $this->hasMany(ProjectAccountingProgressReport::class, 'project_id');
    }
}
