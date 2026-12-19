<?php

namespace App\Http\Controllers;

use App\Services\Docs\DocsCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class DocsController extends Controller
{
    public function __construct(private readonly DocsCatalog $catalog) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('docs/index', [
            'categories' => $this->catalog->categories(),
            'articles' => $this->catalog->articles(),
            'query' => trim((string) ($validated['q'] ?? '')),
        ]);
    }

    public function feedback(Request $request, string $slug): RedirectResponse
    {
        $validated = $request->validate(['helpful' => ['required', 'boolean']]);

        $this->catalog->find($slug);

        $sessionFingerprint = $this->sessionFingerprint($request);
        $rateLimitKey = 'lenya-docs-feedback:'.$sessionFingerprint;

        abort_if(RateLimiter::tooManyAttempts($rateLimitKey, 10), 429);
        RateLimiter::hit($rateLimitKey, 60);

        $now = now();
        DB::table('docs_article_feedback')->upsert(
            [[
                'article_slug' => $slug,
                'session_fingerprint' => $sessionFingerprint,
                'helpful' => (bool) $validated['helpful'],
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['article_slug', 'session_fingerprint'],
            ['helpful', 'updated_at'],
        );

        return redirect()->route('docs.show', ['slug' => $slug]);
    }

    private function sessionFingerprint(Request $request): string
    {
        $key = (string) config('app.key');
        abort_if($key === '', 503);

        return hash_hmac('sha256', $request->session()->getId(), $key);
    }

    public function show(Request $request, string $slug): Response
    {
        $article = $this->catalog->find($slug);
        $feedback = DB::table('docs_article_feedback')
            ->where('article_slug', $slug)
            ->where('session_fingerprint', $this->sessionFingerprint($request))
            ->value('helpful');
        $article['feedback'] = $feedback === null ? null : ((bool) $feedback ? 'yes' : 'no');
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
