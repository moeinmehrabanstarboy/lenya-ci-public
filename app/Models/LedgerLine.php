<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerLine extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            throw new AuthorizationException(
                'Posted ledger records are immutable.',
            );
        });

        static::deleting(function (self $record): void {
            throw new AuthorizationException(
                'Posted ledger records are immutable.',
            );
        });
    }

    use HasFactory;
    use HasTenantScope;

    public const SIDES = ['debit', 'credit'];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'ledger_entry_id',
        'financial_account_id',
        'category_id',
        'cost_center_id',
        'chart_account_id',
        'line_number',
        'side',
        'amount',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'ledger_entry_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinancialCategory::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function chartAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialChartAccount::class, 'chart_account_id');
    }
}
