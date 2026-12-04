<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_runs';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'period_id',
        'tax_rule_set_id',
        'insurance_rule_set_id',
        'branch_id',
        'run_scope_key',
        'revision',
        'status',
        'currency',
        'employee_count',
        'gross_total',
        'deduction_total',
        'tax_total',
        'employee_insurance_total',
        'employer_insurance_total',
        'net_total',
        'journal_entry_id',
        'calculation_hash',
        'idempotency_key',
        'idempotency_hash',
        'generated_by',
        'approved_by',
        'approved_at',
        'locked_by',
        'locked_at',
    ];

    protected $hidden = [
        'gross_total',
        'deduction_total',
        'tax_total',
        'employee_insurance_total',
        'employer_insurance_total',
        'net_total',
        'calculation_hash',
        'idempotency_key',
        'idempotency_hash',
    ];

    protected function casts(): array
    {
        return [
            'gross_total' => 'decimal:4',
            'deduction_total' => 'decimal:4',
            'tax_total' => 'decimal:4',
            'employee_insurance_total' => 'decimal:4',
            'employer_insurance_total' => 'decimal:4',
            'net_total' => 'decimal:4',
            'approved_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function taxRuleSet(): BelongsTo
    {
        return $this->belongsTo(PayrollRuleSet::class, 'tax_rule_set_id');
    }

    public function insuranceRuleSet(): BelongsTo
    {
        return $this->belongsTo(PayrollRuleSet::class, 'insurance_rule_set_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'journal_entry_id');
    }

    public function slips(): HasMany
    {
        return $this->hasMany(PayrollSlip::class, 'run_id');
    }
}
