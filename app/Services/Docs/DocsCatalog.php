<?php

namespace App\Services\Docs;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DocsCatalog
{
    private ?array $publishedDefinitionsCache = null;

    private ?array $articleSummariesCache = null;

    private ?array $articlesCache = null;

    private array $markdownCache = [];

    public function articles(): array
    {
        if ($this->articlesCache !== null) {
            return $this->articlesCache;
        }

        $this->articlesCache = array_map(
            fn (array $article, array $definition): array => $article + [
                'related' => $definition['related'] ?? [],
                'searchText' => $this->searchableText($this->readMarkdown($definition['file'])),
            ],
            $this->summaries(),
            $this->publishedDefinitions()
        );

        return $this->articlesCache;
    }

    /**
     * Lightweight published metadata used by navigation and article pages.
     *
     * Full Markdown-to-HTML conversion for search is deliberately deferred to
     * articles(), which is only needed by the Docs index.
     */
    public function summaries(): array
    {
        if ($this->articleSummariesCache !== null) {
            return $this->articleSummariesCache;
        }

        $this->articleSummariesCache = array_map(function (array $definition): array {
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
                'level' => $definition['level'] ?? 'مقدماتی',
                'publishedAt' => $definition['published_at'],
                'updatedAt' => $definition['updated_at'],
                'status' => $definition['status'],
                'access' => $definition['access'],
                'readingMinutes' => $this->readingMinutes($markdown),
            ];
        }, $this->publishedDefinitions());

        return $this->articleSummariesCache;
    }

    public function categories(): array
    {
        $articles = $this->summaries();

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
            throw new NotFoundHttpException;
        }

        $definition = collect($this->publishedDefinitions())->firstWhere('slug', $slug);
        if (! $definition) {
            throw new NotFoundHttpException;
        }

        $article = collect($this->summaries())->firstWhere('slug', $slug);
        if (! $article) {
            throw new NotFoundHttpException;
        }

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
        ];
    }

    public function related(string $slug): array
    {
        $definition = collect($this->publishedDefinitions())->firstWhere('slug', $slug);
        $relatedSlugs = $definition['related'] ?? [];

        return array_values(array_map(
            fn (array $item): array => $this->navigationSummary($item),
            array_filter(
                $this->summaries(),
                fn (array $item): bool => in_array($item['slug'], $relatedSlugs, true)
            )
        ));
    }

    public function adjacent(string $slug): array
    {
        $articles = $this->summaries();
        $position = array_search($slug, array_column($articles, 'slug'), true);

        return [
            'previousArticle' => $position !== false && $position > 0
                ? $this->navigationSummary($articles[$position - 1])
                : null,
            'nextArticle' => $position !== false && isset($articles[$position + 1])
                ? $this->navigationSummary($articles[$position + 1])
                : null,
        ];
    }

    private function navigationSummary(array $article): array
    {
        return collect($article)->only(['slug', 'title', 'excerpt', 'readingMinutes'])->all();
    }

    private function publishedDefinitions(): array
    {
        if ($this->publishedDefinitionsCache === null) {
            $this->publishedDefinitionsCache = array_values(array_filter(
                config('docs.articles', []),
                fn (array $definition): bool => ($definition['status'] ?? 'draft') === 'published'
                    && ($definition['access'] ?? 'private') === 'public'
            ));
        }

        return $this->publishedDefinitionsCache;
    }

    private function readMarkdown(string $filename): string
    {
        if (! array_key_exists($filename, $this->markdownCache)) {
            $path = resource_path('docs/articles/'.$filename);
            if (! File::isFile($path)) {
                throw new NotFoundHttpException('محتوای این راهنما در دسترس نیست.');
            }

            $this->markdownCache[$filename] = File::get($path);
        }

        return $this->markdownCache[$filename];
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
