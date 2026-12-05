<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollContract extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_contracts';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'employee_id',
        'branch_id',
        'cost_center_id',
        'contract_number',
        'employment_type',
        'job_title',
        'department_name',
        'starts_on',
        'ends_on',
        'pay_frequency',
        'base_salary',
        'currency',
        'weekly_working_hours',
        'status',
        'created_by',
    ];

    protected $hidden = [
        'base_salary',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'base_salary' => 'decimal:4',
            'weekly_working_hours' => 'decimal:4',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function slips(): HasMany
    {
        return $this->hasMany(PayrollSlip::class, 'contract_id');
    }

    public function terminations(): HasMany
    {
        return $this->hasMany(PayrollContractTermination::class, 'contract_id');
    }
}
