<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PaymentEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'payment_id',
        'event_type',
        'from_status',
        'to_status',
        'actor_user_id',
        'provider_event_id',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Payment history is append-only.');
        });

        static::deleting(function (): never {
            throw new LogicException('Payment history is append-only.');
        });
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
