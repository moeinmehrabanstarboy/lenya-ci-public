<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class PlatformAnnouncement extends Model
{
    public const CATEGORIES = ['product', 'workspace', 'billing', 'security'];
    public const SECURITY_CATEGORY = 'security';

    protected $fillable = ['title', 'body', 'category', 'created_by'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'platform_announcement_user', 'announcement_id', 'user_id')
            ->withPivot(['id', 'read_at', 'archived_at'])->withTimestamps();
    }
}
