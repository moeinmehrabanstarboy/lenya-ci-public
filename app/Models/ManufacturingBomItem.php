<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingBomItem extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'bom_id', 'product_id', 'unit_id',
        'quantity', 'scrap_percent', 'supply_mode', 'line_number', 'notes',
        'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'scrap_percent' => 'decimal:4'];
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ManufacturingBom::class, 'bom_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OperationsUnit::class, 'unit_id');
    }

    public function alternatives(): HasMany
    {
        return $this->hasMany(ManufacturingBomItemAlternative::class, 'bom_item_id');
    }
}
