<?php

namespace App\Http\Controllers;

use App\Services\Docs\DocsCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocsController extends Controller
{
    public function __construct(private readonly DocsCatalog $catalog)
    {
    }

    public function index(Request $request): Response
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('docs/index', [
            'categories' => $this->catalog->categories(),
            'articles' => $this->catalog->articles(),
            'query' => trim((string) ($validated['q'] ?? '')),
        ]);
    }

    public function show(string $slug): Response
    {
        $article = $this->catalog->find($slug);
        $allArticles = $this->catalog->articles();
        $position = array_search($slug, array_column($allArticles, 'slug'), true);

        return Inertia::render('docs/show', [
            'categories' => $this->catalog->categories(),
            'articles' => $allArticles,
            'article' => $article,
            'relatedArticles' => $this->catalog->related($slug),
            'previousArticle' => $position !== false && $position > 0 ? $allArticles[$position - 1] : null,
            'nextArticle' => $position !== false && isset($allArticles[$position + 1]) ? $allArticles[$position + 1] : null,
        ]);
    }
}
