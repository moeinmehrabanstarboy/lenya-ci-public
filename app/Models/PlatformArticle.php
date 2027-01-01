<?php

namespace App\Models;

use App\Models\Growth\GrowthMediaAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PlatformArticle extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'body',
        'category',
        'tags',
        'cover_image_path',
        'cover_media_asset_id',
        'cover_alt_text',
        'cover_caption',
        'seo_title',
        'seo_description',
        'social_title',
        'social_description',
        'canonical_url',
        'is_featured',
        'status',
        'published_at',
        'scheduled_at',
        'author_id',
    ];

    protected $appends = ['cover_image_url', 'cover_image_alt', 'reading_minutes'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(GrowthMediaAsset::class, 'cover_media_asset_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PlatformArticleRevision::class, 'article_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        if ($this->cover_media_asset_id) {
            $published = $this->status === 'published'
                && $this->published_at !== null
                && $this->published_at->lte(now());

            return $published
                ? '/growth/media/'.$this->cover_media_asset_id.'/published-preview'
                : '/admin/growth/media/'.$this->cover_media_asset_id.'/preview';
        }

        if (! $this->cover_image_path) {
            return null;
        }

        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->lte(now())
            ? '/articles/'.$this->slug.'/cover'
            : '/admin/growth/articles/'.$this->getKey().'/cover';
    }

    public function getCoverImageAltAttribute(): string
    {
        return trim((string) $this->cover_alt_text) !== ''
            ? (string) $this->cover_alt_text
            : $this->title;
    }

    public function getReadingMinutesAttribute(): int
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $this->body, $matches);

        return max(1, (int) ceil(count($matches[0]) / 220));
    }
}
