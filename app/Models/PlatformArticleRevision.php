<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Growth\GrowthMediaAsset;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class PlatformArticleRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'article_id',
        'revision_number',
        'snapshot',
        'editor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(PlatformArticle::class, 'article_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id');
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(
            GrowthMediaAsset::class,
            'platform_article_revision_media',
            'revision_id',
            'media_asset_id',
        );
    }
}
