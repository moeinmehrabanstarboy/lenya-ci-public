<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalContractPayment extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'rental_contract_id',
        'financial_account_id', 'journal_entry_id', 'created_by', 'amount',
        'currency', 'idempotency_key', 'payload_hash', 'note', 'received_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'received_at' => 'immutable_datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(RentalContract::class, 'rental_contract_id');
    }
}
