<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class RentalContract extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'rental_asset_id', 'rental_booking_id',
        'customer_party_id', 'created_by', 'contract_number', 'customer_name',
        'customer_phone', 'customer_email', 'start_date', 'expected_return_date',
        'handed_over_at', 'returned_at', 'handover_condition', 'handover_notes',
        'return_condition', 'return_notes', 'daily_rate_snapshot',
        'late_fee_per_day_snapshot', 'security_deposit_amount', 'deposit_received_amount',
        'deposit_applied_amount', 'deposit_refundable_amount', 'deposit_financial_account_id',
        'deposit_ledger_entry_id', 'settlement_ledger_entry_id', 'rental_days', 'late_days',
        'rent_amount', 'late_fee_amount', 'damage_fee_amount', 'total_charge',
        'received_amount', 'outstanding_amount', 'currency', 'status',
        'idempotency_key', 'payload_hash', 'revision',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'expected_return_date' => 'immutable_date',
            'handed_over_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
            'daily_rate_snapshot' => 'decimal:4',
            'late_fee_per_day_snapshot' => 'decimal:4',
            'security_deposit_amount' => 'decimal:4',
            'deposit_received_amount' => 'decimal:4',
            'deposit_applied_amount' => 'decimal:4',
            'deposit_refundable_amount' => 'decimal:4',
            'rent_amount' => 'decimal:4',
            'late_fee_amount' => 'decimal:4',
            'damage_fee_amount' => 'decimal:4',
            'total_charge' => 'decimal:4',
            'received_amount' => 'decimal:4',
            'outstanding_amount' => 'decimal:4',
            'rental_days' => 'integer',
            'late_days' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(RentalAsset::class, 'rental_asset_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'rental_booking_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RentalEvent::class, 'rental_contract_id');
    }

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('Rental contracts must not be deleted.');
        });
    }
}
