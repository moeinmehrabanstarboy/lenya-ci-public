<?php

namespace App\Ai\Knowledge\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiKnowledgeSource extends Model
{
    protected $table = 'ai_knowledge_sources';

    protected $fillable = [
        'tenant_id', 'workspace_id', 'created_by', 'title', 'original_filename',
        'mime_type', 'file_size', 'checksum', 'storage_path', 'status',
        'retention_until', 'processed_at', 'deleted_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'retention_until' => 'immutable_datetime',
            'processing_started_at' => 'immutable_datetime',
            'processing_attempts' => 'integer',
            'processed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(AiKnowledgeChunk::class, 'source_id');
    }
}
