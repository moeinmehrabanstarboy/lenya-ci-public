<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxInvoiceProfile extends Model
{
    use HasTenantScope;

    protected $table = 'tax_invoice_profiles';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'scope_key',
        'seller_legal_name',
        'taxpayer_identifier',
        'terminal_id',
        'economic_code',
        'credential_reference',
        'environment',
        'provider_key',
        'status',
        'reviewed_at',
        'reviewed_by',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'taxpayer_identifier',
        'terminal_id',
        'economic_code',
        'credential_reference',
    ];

    protected function casts(): array
    {
        return [
            'taxpayer_identifier' => 'encrypted',
            'terminal_id' => 'encrypted',
            'economic_code' => 'encrypted',
            'credential_reference' => 'encrypted',
            'reviewed_at' => 'datetime',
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
}
