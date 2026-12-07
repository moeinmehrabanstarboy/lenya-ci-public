<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PayrollSlipCalculationSnapshot extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_slip_calculation_snapshots';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'slip_id',
        'run_id',
        'employee_id',
        'contract_id',
        'branch_id',
        'period_id',
        'snapshot_version',
        'snapshot_ciphertext',
        'snapshot_hash',
        'captured_at',
    ];

    protected $hidden = [
        'snapshot_ciphertext',
        'snapshot_hash',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'immutable_datetime',
        ];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(PayrollSlip::class, 'slip_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(PayrollContract::class, 'contract_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }
}
