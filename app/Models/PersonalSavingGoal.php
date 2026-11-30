<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalSavingGoal extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'financial_account_id',
        'created_by',
        'name',
        'target_amount',
        'target_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:4',
            'target_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
