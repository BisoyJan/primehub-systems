<?php

namespace App\Http\Controllers;

use App\Http\Requests\KnowledgeBaseTaxonomyRequest;
use App\Http\Traits\RedirectsWithFlashMessages;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseCategory;
use App\Models\KnowledgeBaseTag;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class KnowledgeBaseTaxonomyController extends Controller
{
    use RedirectsWithFlashMessages;

    public function index(): Response
    {
        $this->authorize('manageTaxonomy', KnowledgeBaseArticle::class);

        return Inertia::render('KnowledgeBase/Taxonomy', [
            'categories' => KnowledgeBaseCategory::orderBy('name')->get(['id', 'name', 'is_active']),
            'tags' => KnowledgeBaseTag::orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(KnowledgeBaseTaxonomyRequest $request, string $kind): RedirectResponse
    {
        $model = $kind === 'categories' ? KnowledgeBaseCategory::class : KnowledgeBaseTag::class;
        $model::create($request->validated());

        return $this->backWithFlash('Taxonomy saved.');
    }

    public function update(KnowledgeBaseTaxonomyRequest $request, string $kind, int $id): RedirectResponse
    {
        $model = $kind === 'categories' ? KnowledgeBaseCategory::class : KnowledgeBaseTag::class;
        $model::findOrFail($id)->update($request->validated());

        return $this->backWithFlash('Taxonomy updated. Historical labels are preserved.');
    }
}
