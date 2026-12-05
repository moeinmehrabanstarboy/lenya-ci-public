<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PayrollContractTermination extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_contract_terminations';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'employee_id',
        'contract_id',
        'last_working_day',
        'reason',
        'before_snapshot',
        'after_snapshot',
        'employee_before_snapshot',
        'employee_after_snapshot',
        'created_by',
    ];

    protected $hidden = [
        'before_snapshot',
        'after_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'last_working_day' => 'date',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'employee_before_snapshot' => 'array',
            'employee_after_snapshot' => 'array',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
