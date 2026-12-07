<?php

namespace App\Http\Controllers;

use App\Http\Traits\RedirectsWithFlashMessages;
use App\Models\KnowledgeBaseArticle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class KnowledgeBaseBookmarkController extends Controller
{
    use RedirectsWithFlashMessages;

    public function store(Request $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        $article->getConnection()->transaction(function () use ($request, $article): void {
            $article = KnowledgeBaseArticle::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless($request->user()->can('view', $article), 404);
            $article->bookmarkedBy()->syncWithoutDetaching([$request->user()->id]);
        });

        return $this->backWithFlash('Article bookmarked.');
    }

    public function destroy(Request $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        abort_unless($request->user()->can('view', $article), 404);
        $article->bookmarkedBy()->detach($request->user()->id);

        return $this->backWithFlash('Bookmark removed.');
    }
}
