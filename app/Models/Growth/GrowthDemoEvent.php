<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthDemoEvent extends Model
{
    protected $table = 'growth_demo_events';

    public $timestamps = false;

    protected $fillable = ['session_id', 'event_name', 'payload', 'occurred_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GrowthDemoSession::class, 'session_id');
    }
}
