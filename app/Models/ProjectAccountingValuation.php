<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAccountingValuation extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'project_id', 'contract_id', 'contract_revision_id',
        'correction_of_id', 'cancelled_correction_of_id', 'valuation_number', 'valuation_type', 'period_start', 'period_end',
        'currency', 'gross_amount', 'advance_recovery', 'retention_amount', 'deductions_amount',
        'net_amount', 'received_amount', 'due_on', 'journal_entry_id', 'status',
        'idempotency_key', 'payload_hash', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_on' => 'date',
            'gross_amount' => 'decimal:4',
            'advance_recovery' => 'decimal:4',
            'retention_amount' => 'decimal:4',
            'deductions_amount' => 'decimal:4',
            'net_amount' => 'decimal:4',
            'received_amount' => 'decimal:4',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingProject::class, 'project_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingContract::class, 'contract_id');
    }

    public function cancelledOriginal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cancelled_correction_of_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProjectAccountingValuationItem::class, 'valuation_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ProjectAccountingValuationPayment::class, 'valuation_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_of_id');
    }
}
