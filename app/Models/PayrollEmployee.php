<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollEmployee extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_employees';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'cost_center_id',
        'employee_code',
        'full_name',
        'national_id',
        'national_id_fingerprint',
        'mobile_phone',
        'work_email',
        'birth_date',
        'hired_at',
        'terminated_at',
        'employment_status',
        'created_by',
    ];

    protected $hidden = [
        'full_name',
        'birth_date',
        'national_id',
        'national_id_fingerprint',
        'mobile_phone',
        'work_email',
    ];

    protected function casts(): array
    {
        return [
            'full_name' => 'encrypted',
            'national_id' => 'encrypted',
            'mobile_phone' => 'encrypted',
            'work_email' => 'encrypted',
            'birth_date' => 'date',
            'hired_at' => 'date',
            'terminated_at' => 'date',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(PayrollContract::class, 'employee_id');
    }

    public function slips(): HasMany
    {
        return $this->hasMany(PayrollSlip::class, 'employee_id');
    }
}
