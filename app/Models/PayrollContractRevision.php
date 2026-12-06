<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PayrollContractRevision extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_contract_revisions';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'employee_id',
        'previous_contract_id',
        'replacement_contract_id',
        'effective_on',
        'reason',
        'before_snapshot',
        'after_snapshot',
        'created_by',
    ];

    protected $hidden = [
        'before_snapshot',
        'after_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'effective_on' => 'date',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function previousContract(): BelongsTo
    {
        return $this->belongsTo(PayrollContract::class, 'previous_contract_id');
    }

    public function replacementContract(): BelongsTo
    {
        return $this->belongsTo(PayrollContract::class, 'replacement_contract_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
