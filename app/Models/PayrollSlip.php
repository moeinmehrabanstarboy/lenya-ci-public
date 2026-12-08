<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PayrollSlip extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_slips';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'run_id',
        'employee_id',
        'contract_id',
        'branch_id',
        'cost_center_id',
        'currency',
        'gross_amount',
        'deduction_amount',
        'tax_amount',
        'employee_insurance_amount',
        'employer_insurance_amount',
        'net_amount',
        'status',
        'issued_at',
    ];

    protected $hidden = [
        'gross_amount',
        'deduction_amount',
        'tax_amount',
        'employee_insurance_amount',
        'employer_insurance_amount',
        'net_amount',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:4',
            'deduction_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'employee_insurance_amount' => 'decimal:4',
            'employer_insurance_amount' => 'decimal:4',
            'net_amount' => 'decimal:4',
            'issued_at' => 'immutable_datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(PayrollContract::class, 'contract_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollSlipLine::class, 'slip_id');
    }

    public function calculationSnapshot(): HasOne
    {
        return $this->hasOne(PayrollSlipCalculationSnapshot::class, 'slip_id');
    }
}
