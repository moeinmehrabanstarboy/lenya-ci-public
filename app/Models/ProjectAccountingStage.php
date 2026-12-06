<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingStage extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'project_id', 'parent_stage_id', 'code', 'title',
        'weight_percent', 'budget_amount', 'planned_start_on', 'planned_finish_on',
        'sort_order', 'status', 'approved_by', 'approved_at',
        'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'weight_percent' => 'decimal:4',
            'budget_amount' => 'decimal:4',
            'planned_start_on' => 'date',
            'planned_finish_on' => 'date',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingProject::class, 'project_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_stage_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_stage_id')->orderBy('sort_order');
    }
}
