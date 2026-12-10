<?php

namespace App\Ai\Knowledge\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiKnowledgeChunk extends Model
{
    protected $table = 'ai_knowledge_chunks';

    protected $fillable = [
        'tenant_id', 'workspace_id', 'source_id', 'chunk_index', 'page_number',
        'content', 'search_terms', 'token_count', 'content_hash', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'encrypted',
            'search_terms' => 'array',
            'metadata' => 'array',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(AiKnowledgeSource::class, 'source_id');
    }
}
