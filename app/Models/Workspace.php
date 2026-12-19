<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Workspace extends Model
{
    use HasFactory;
    use HasTenantScope;

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    protected $fillable = [
        'tenant_id',
        'type',
        'workspace_profile',
        'name',
        'slug',
        'personal_tenant_id',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function organization(): HasOne
    {
        return $this->hasOne(Organization::class, 'workspace_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'workspace_id');
    }

    public function industryPackInstallations(): HasMany
    {
        return $this->hasMany(IndustryPackInstallation::class, 'workspace_id');
    }

    public function brand(): HasOne
    {
        return $this->hasOne(WorkspaceBrand::class, 'workspace_id');
    }

    public function brandAssets(): HasMany
    {
        return $this->hasMany(WorkspaceBrandAsset::class, 'workspace_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'workspace_user',
            'workspace_id',
            'user_id'
        )->withPivot([
            'id',
            'tenant_id',
            'role',
            'status',
        ])->wherePivot('status', 'active')->withTimestamps();
    }

    public function isPersonal(): bool
    {
        return $this->type === 'personal';
    }

    public function isBusiness(): bool
    {
        return $this->type === 'business';
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
