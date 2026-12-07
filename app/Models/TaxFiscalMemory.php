<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaxFiscalMemory extends Model
{
    use HasTenantScope;

    protected $table = 'tax_fiscal_memories';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'tax_profile_id',
        'label',
        'fiscal_memory_identifier',
        'identifier_fingerprint',
        'environment',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'fiscal_memory_identifier',
        'identifier_fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_memory_identifier' => 'encrypted',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TaxInvoiceProfile::class, 'tax_profile_id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(TaxCredential::class, 'tax_fiscal_memory_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaxFiscalMemoryEvent::class, 'tax_fiscal_memory_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
