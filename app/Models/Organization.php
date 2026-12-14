<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    use HasFactory;
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'name',
        'legal_name',
        'business_type',
        'industry_type',
        'contracting_type',
        'registration_number',
        'tax_id',
        'email',
        'phone',
        'website',
        'country_code',
        'province',
        'city',
        'address',
        'postal_code',
        'timezone',
        'currency',
        'currency_precision',
        'rounding_mode',
        'status',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'organization_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
