<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PayrollRunCorrectionEvent extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_run_correction_events';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'correction_id',
        'event_key',
        'from_status',
        'to_status',
        'summary',
        'metadata',
        'actor_user_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(PayrollRunCorrection::class, 'correction_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
