<?php

namespace App\Services\Docs;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DocsCatalog
{
    public function articles(): array
    {
        $definitions = array_values(array_filter(
            config('docs.articles', []),
            fn (array $definition): bool => ($definition['status'] ?? 'draft') === 'published'
                && ($definition['access'] ?? 'private') === 'public'
        ));

        return array_map(function (array $definition): array {
            $markdown = $this->readMarkdown($definition['file']);
            $category = collect(config('docs.categories', []))->firstWhere('slug', $definition['category']);

            return [
                'slug' => $definition['slug'],
                'title' => $definition['title'],
                'excerpt' => $definition['excerpt'],
                'categorySlug' => $definition['category'],
                'category' => $category['title'] ?? 'راهنمای لنیا',
                'tags' => $definition['tags'] ?? [],
                'popular' => (bool) ($definition['popular'] ?? false),
                'featured' => (bool) ($definition['featured'] ?? false),
                'related' => $definition['related'] ?? [],
                'level' => $definition['level'] ?? 'مقدماتی',
                'publishedAt' => $definition['published_at'],
                'updatedAt' => $definition['updated_at'],
                'status' => $definition['status'],
                'access' => $definition['access'],
                'readingMinutes' => $this->readingMinutes($markdown),
                'searchText' => $this->searchableText($markdown),
            ];
        }, $definitions);
    }

    public function categories(): array
    {
        $articles = $this->articles();

        return array_map(function (array $category) use ($articles): array {
            $items = array_values(array_map(
                fn (array $article): array => collect($article)->only(['slug', 'title', 'excerpt', 'readingMinutes', 'popular'])->all(),
                array_filter($articles, fn (array $article): bool => $article['categorySlug'] === $category['slug'])
            ));

            return $category + ['items' => $items, 'articleCount' => count($items)];
        }, config('docs.categories', []));
    }

    public function find(string $slug): array
    {
        if (! preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug)) {
            throw new NotFoundHttpException();
        }

        $definition = collect(config('docs.articles', []))->firstWhere('slug', $slug);
        if (! $definition || ($definition['status'] ?? 'draft') !== 'published' || ($definition['access'] ?? 'private') !== 'public') {
            throw new NotFoundHttpException();
        }

        $article = collect($this->articles())->firstWhere('slug', $slug);
        $markdown = $this->readMarkdown($definition['file']);
        $toc = [];
        $headingIndex = 0;
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        $html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function (array $match) use (&$toc, &$headingIndex): string {
            $headingIndex++;
            $title = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $id = (Str::slug($title) ?: 'section').'-'.$headingIndex;
            $toc[] = ['id' => $id, 'title' => $title, 'level' => (int) $match[1]];

            return '<h'.$match[1].' id="'.$id.'">'.$match[2].'</h'.$match[1].'>';
        }, $html) ?? $html;

        return $article + [
            'bodyHtml' => $html,
            'toc' => $toc,
            'bodyText' => $this->searchableText($markdown),
        ];
    }

    public function related(string $slug): array
    {
        $definition = collect(config('docs.articles', []))->firstWhere('slug', $slug);
        $relatedSlugs = $definition['related'] ?? [];

        return array_values(array_filter(
            $this->articles(),
            fn (array $item): bool => in_array($item['slug'], $relatedSlugs, true)
        ));
    }

    private function readMarkdown(string $filename): string
    {
        $path = resource_path('docs/articles/'.$filename);
        if (! File::isFile($path)) {
            throw new NotFoundHttpException('محتوای این راهنما در دسترس نیست.');
        }

        return File::get($path);
    }

    private function searchableText(string $markdown): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    private function readingMinutes(string $markdown): int
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $markdown, $matches);

        return max(1, (int) ceil(count($matches[0] ?? []) / 180));
    }
}
