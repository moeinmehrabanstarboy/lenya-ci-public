<?php

namespace App\Ai\Memory\Models;

use Illuminate\Database\Eloquent\Model;

class AiPrivateMemory extends Model
{
    protected $table = 'ai_private_memories';

    protected $fillable = [
        'tenant_id', 'workspace_id', 'user_id', 'title', 'content',
        'source_type', 'source_id', 'source_title', 'sensitivity',
        'conversation_id', 'consent_granted_at', 'expires_at',
        'last_accessed_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'encrypted',
            'consent_granted_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'last_accessed_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }
}
