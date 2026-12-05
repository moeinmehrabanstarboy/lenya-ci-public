<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingProgressReport extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'project_id', 'report_number', 'period_start',
        'period_end', 'summary', 'status', 'weighted_physical_progress',
        'weighted_financial_progress', 'idempotency_key', 'payload_hash',
        'submitted_by', 'approved_by', 'submitted_at', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'weighted_physical_progress' => 'decimal:4',
            'weighted_financial_progress' => 'decimal:4',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingProject::class, 'project_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProjectAccountingProgressItem::class, 'progress_report_id');
    }
}
