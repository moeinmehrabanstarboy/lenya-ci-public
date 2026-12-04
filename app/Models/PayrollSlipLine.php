<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSlipLine extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_slip_lines';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'slip_id',
        'component_code',
        'line_type',
        'description',
        'quantity',
        'unit_rate',
        'amount',
        'is_taxable',
        'is_insurable',
        'is_employer_cost',
        'display_order',
    ];

    protected $hidden = [
        'quantity',
        'unit_rate',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_rate' => 'decimal:4',
            'amount' => 'decimal:4',
            'is_taxable' => 'boolean',
            'is_insurable' => 'boolean',
            'is_employer_cost' => 'boolean',
        ];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(PayrollSlip::class, 'slip_id');
    }
}
