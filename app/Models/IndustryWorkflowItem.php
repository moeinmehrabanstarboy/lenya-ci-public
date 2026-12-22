<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class IndustryWorkflowItem extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'linked_sales_order_id',
        'linked_product_id',
        'linked_stock_reservation_id',
        'linked_supplier_party_id',
        'domain_key',
        'record_type',
        'reference',
        'title',
        'contact_name',
        'contact_phone',
        'scheduled_at',
        'due_on',
        'quantity',
        'unit',
        'amount',
        'currency',
        'status',
        'details',
        'revision',
        'created_by',
        'updated_by',
        'idempotency_key',
        'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'immutable_datetime',
            'due_on' => 'immutable_date',
            'quantity' => 'decimal:4',
            'amount' => 'decimal:4',
            'details' => 'array',
            'revision' => 'integer',
            'linked_sales_order_id' => 'integer',
            'linked_product_id' => 'integer',
            'linked_stock_reservation_id' => 'integer',
            'linked_supplier_party_id' => 'integer',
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

    public function events(): HasMany
    {
        return $this->hasMany(IndustryWorkflowEvent::class, 'item_id')
            ->where('tenant_id', $this->tenant_id)
            ->where('workspace_id', $this->workspace_id)
            ->orderBy('revision');
    }
}
