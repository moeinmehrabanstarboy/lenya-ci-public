<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthLeadNote extends Model
{
    protected $table = 'growth_lead_notes';

    protected $fillable = ['lead_id', 'author_id', 'body'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(GrowthLead::class, 'lead_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
