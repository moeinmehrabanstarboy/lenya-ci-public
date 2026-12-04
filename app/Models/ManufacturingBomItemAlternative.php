<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingBomItemAlternative extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'bom_item_id', 'product_id',
        'quantity_factor', 'notes',
    ];

    protected function casts(): array
    {
        return ['quantity_factor' => 'decimal:4'];
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(ManufacturingBomItem::class, 'bom_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }
}
