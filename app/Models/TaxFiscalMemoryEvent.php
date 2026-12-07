<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxFiscalMemoryEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $table = 'tax_fiscal_memory_events';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'tax_fiscal_memory_id',
        'event_key',
        'from_status',
        'to_status',
        'summary',
        'actor_user_id',
        'occurred_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function fiscalMemory(): BelongsTo
    {
        return $this->belongsTo(TaxFiscalMemory::class, 'tax_fiscal_memory_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
