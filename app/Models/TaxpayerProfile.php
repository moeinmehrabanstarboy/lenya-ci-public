<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaxpayerProfile extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'seller_legal_name',
        'taxpayer_identifier',
        'economic_code',
        'status',
        'verified_by',
        'verified_at',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'taxpayer_identifier',
        'economic_code',
    ];

    protected function casts(): array
    {
        return [
            'taxpayer_identifier' => 'encrypted',
            'economic_code' => 'encrypted',
            'verified_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function fiscalMemories(): HasMany
    {
        return $this->hasMany(TaxFiscalMemory::class, 'taxpayer_profile_id');
    }
}
