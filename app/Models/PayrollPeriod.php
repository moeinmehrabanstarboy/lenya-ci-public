<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_periods';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'period_code',
        'title',
        'starts_on',
        'ends_on',
        'pay_frequency',
        'payable_on',
        'status',
        'approved_by',
        'approved_at',
        'locked_by',
        'locked_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'payable_on' => 'date',
            'approved_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PayrollRun::class, 'period_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
