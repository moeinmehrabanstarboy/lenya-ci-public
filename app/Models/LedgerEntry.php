<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LedgerEntry extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            throw new AuthorizationException(
                'Posted ledger records are immutable.'
            );
        });

        static::deleting(function (self $record): void {
            throw new AuthorizationException(
                'Posted ledger records are immutable.'
            );
        });
    }

    use HasFactory;
    use HasTenantScope;

    public const TYPES = ['income', 'expense', 'transfer', 'journal', 'reversal'];

    public const POSTABLE_TYPES = ['income', 'expense', 'transfer'];

    protected $hidden = [
        'idempotency_key',
        'idempotency_hash',
    ];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'type',
        'amount',
        'currency',
        'base_currency',
        'exchange_rate',
        'base_amount',
        'description',
        'occurred_at',
        'created_by',
        'reversal_of_id',
        'idempotency_key',
        'idempotency_hash',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:4',
            'base_amount' => 'decimal:4',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LedgerLine::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}
