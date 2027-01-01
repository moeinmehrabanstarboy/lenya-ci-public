<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class RentalEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'aggregate_type', 'aggregate_id',
        'rental_asset_id', 'rental_booking_id', 'rental_contract_id', 'revision',
        'event_type', 'from_status', 'to_status', 'payload', 'idempotency_key',
        'actor_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'revision' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Rental history events are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Rental history events cannot be deleted.');
        });
    }
}
