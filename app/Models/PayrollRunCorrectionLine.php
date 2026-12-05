<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PayrollRunCorrectionLine extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_run_correction_lines';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'correction_id',
        'original_slip_id',
        'employee_id',
        'correction_type',
        'component_code',
        'description',
        'amount_delta',
        'chart_account_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_delta' => 'decimal:4',
        ];
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(PayrollRunCorrection::class, 'correction_id');
    }

    public function originalSlip(): BelongsTo
    {
        return $this->belongsTo(PayrollSlip::class, 'original_slip_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function chartAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialChartAccount::class, 'chart_account_id');
    }
}
