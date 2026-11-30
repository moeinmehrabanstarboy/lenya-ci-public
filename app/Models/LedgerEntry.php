<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerEntry extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Posted ledger records are immutable.'
            );
        });

        static::deleting(function (self $record): void {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Posted ledger records are immutable.'
            );
        });
    }

    use HasFactory;
    use HasTenantScope;

    public const TYPES = ['income', 'expense', 'transfer'];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'type',
        'amount',
        'currency',
        'description',
        'occurred_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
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
}
