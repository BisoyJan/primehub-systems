<?php

namespace App\Http\Controllers;

use App\Http\Requests\KnowledgeBaseTransitionRequest;
use App\Http\Traits\RedirectsWithFlashMessages;
use App\Models\KnowledgeBaseArticle;
use App\Services\KnowledgeBaseService;
use Illuminate\Http\RedirectResponse;

class KnowledgeBaseReviewController extends Controller
{
    use RedirectsWithFlashMessages;

    public function __construct(private KnowledgeBaseService $service) {}

    public function submit(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        return $this->transition($request, $article, 'submit', 'Article submitted for review.');
    }

    public function publish(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        return $this->transition($request, $article, 'publish', 'Article published.');
    }

    public function approve(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        return $this->transition($request, $article, 'approve', 'Article approved and published.');
    }

    public function reject(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        return $this->transition($request, $article, 'reject', 'Revision rejected. The author has been notified.');
    }

    public function withdraw(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        return $this->transition($request, $article, 'withdraw', 'Submission withdrawn. A new draft is ready to edit.');
    }

    private function transition(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article, string $action, string $message): RedirectResponse
    {
        $this->service->transition($request->user(), $article, $request->integer('base_revision_id'), $action, $request->validated('reason'));
        $article->refresh();

        return redirect()->route('knowledge-base.revisions.show', [$article->id, $article->current_revision_id])
            ->with('message', $message)->with('type', 'success');
    }
}
