<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class FixedAssetStocktake extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'created_by',
        'title',
        'status',
        'asset_count',
        'counted_count',
        'found_count',
        'missing_count',
        'revision',
        'started_at',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'asset_count' => 'integer',
            'counted_count' => 'integer',
            'found_count' => 'integer',
            'missing_count' => 'integer',
            'revision' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FixedAssetStocktakeItem::class, 'stocktake_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FixedAssetStocktakeEvent::class, 'stocktake_id');
    }

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('Fixed asset stocktakes must not be deleted.');
        });
    }
}
