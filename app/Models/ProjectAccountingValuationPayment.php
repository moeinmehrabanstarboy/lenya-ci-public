<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectAccountingValuationPayment extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'valuation_id', 'financial_account_id',
        'ledger_entry_id', 'amount', 'currency', 'idempotency_key', 'payload_hash',
        'received_by', 'received_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'received_at' => 'immutable_datetime'];
    }

    public function valuation(): BelongsTo
    {
        return $this->belongsTo(ProjectAccountingValuation::class, 'valuation_id');
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'ledger_entry_id');
    }
}
