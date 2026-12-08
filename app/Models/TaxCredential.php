<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaxCredential extends Model
{
    use HasTenantScope;

    protected $table = 'tax_credentials';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'tax_fiscal_memory_id',
        'version',
        'provider_key',
        'key_reference',
        'certificate_pem',
        'certificate_fingerprint',
        'certificate_serial',
        'certificate_valid_from',
        'certificate_valid_until',
        'status',
        'created_by',
    ];

    protected $hidden = [
        'key_reference',
        'certificate_pem',
    ];

    protected function casts(): array
    {
        return [
            'key_reference' => 'encrypted',
            'certificate_pem' => 'encrypted',
            'certificate_valid_from' => 'immutable_datetime',
            'certificate_valid_until' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function fiscalMemory(): BelongsTo
    {
        return $this->belongsTo(TaxFiscalMemory::class, 'tax_fiscal_memory_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaxCredentialEvent::class, 'tax_credential_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
