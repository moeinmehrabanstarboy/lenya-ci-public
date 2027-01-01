<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialAccount extends Model
{
    use HasFactory;
    use HasTenantScope;

    public const TYPES = ['cash', 'bank', 'wallet', 'other'];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'shared_account_id',
        'name',
        'type',
        'currency',
        'institution_name',
        'reference_hint',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function revisionFingerprint(): string
    {
        return hash('sha256', implode('\\0', [
            (string) $this->getKey(),
            (string) $this->name,
            (string) $this->type,
            (string) $this->currency,
            $this->branch_id === null ? '' : (string) $this->branch_id,
            $this->is_active ? '1' : '0',
            (string) ($this->institution_name ?? ''),
            (string) ($this->reference_hint ?? ''),
            $this->updated_at?->format('Y-m-d H:i:s.uP') ?? '',
        ]));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sharedAccount(): BelongsTo
    {
        return $this->belongsTo(self::class, 'shared_account_id');
    }
}
