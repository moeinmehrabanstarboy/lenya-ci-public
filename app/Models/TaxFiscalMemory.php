<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaxFiscalMemory extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'taxpayer_profile_id',
        'branch_id',
        'fiscal_memory_identifier',
        'label',
        'status',
        'verified_by',
        'verified_at',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'fiscal_memory_identifier',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_memory_identifier' => 'encrypted',
            'verified_at' => 'immutable_datetime',
        ];
    }

    public function taxpayerProfile(): BelongsTo
    {
        return $this->belongsTo(TaxpayerProfile::class, 'taxpayer_profile_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(TaxCredential::class, 'fiscal_memory_id');
    }
}
