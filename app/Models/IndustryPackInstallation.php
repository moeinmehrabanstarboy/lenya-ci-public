<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IndustryPackInstallation extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'pack_id',
        'pack_version',
        'platform_version',
        'profile_id',
        'manifest_hash',
        'status',
        'revision',
        'enabled_modules',
        'settings',
        'installed_at',
        'upgraded_at',
        'disabled_at',
        'installed_by',
        'last_changed_by',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'enabled_modules' => 'array',
            'settings' => 'array',
            'installed_at' => 'immutable_datetime',
            'upgraded_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function installer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'installed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(IndustryPackInstallationEvent::class, 'installation_id');
    }
}
