<?php

namespace App\Http\Controllers;

use App\Http\Requests\KnowledgeBaseFilterRequest;
use App\Http\Requests\KnowledgeBaseTransitionRequest;
use App\Http\Requests\SaveKnowledgeBaseArticleRequest;
use App\Http\Traits\RedirectsWithFlashMessages;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseCategory;
use App\Models\KnowledgeBaseRevision;
use App\Models\KnowledgeBaseTag;
use App\Models\User;
use App\Services\KnowledgeBaseContentService;
use App\Services\KnowledgeBaseService;
use App\Services\PermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class KnowledgeBaseArticleController extends Controller
{
    use RedirectsWithFlashMessages;

    public function __construct(private KnowledgeBaseService $service, private KnowledgeBaseContentService $content) {}

    public function index(KnowledgeBaseFilterRequest $request): Response
    {
        $filters = $request->validated();
        $search = trim($filters['search'] ?? '');
        $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $bodyLiteral = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], htmlspecialchars($search, ENT_NOQUOTES));
        $user = $request->user();
        $query = KnowledgeBaseArticle::query()->published()
            ->unless($user->can('viewRestricted', KnowledgeBaseArticle::class), fn (Builder $articles) => $articles->readableBy($user))
            ->with(['publishedRevision.tags', 'publishedRevision.author'])
            ->withExists(['bookmarkedBy as bookmarked' => fn ($q) => $q->where('users.id', $request->user()->id)])
            ->whereHas('publishedRevision', function (Builder $query) use ($filters, $search, $literal, $bodyLiteral): void {
                $query->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
                    ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                    ->when($filters['tag_id'] ?? null, fn ($q, $id) => $q->whereHas('tags', fn ($tags) => $tags->where('knowledge_base_tags.id', $id)));
                if ($search !== '') {
                    $query->where(function (Builder $q) use ($literal, $bodyLiteral): void {
                        $q->whereRaw("title LIKE ? ESCAPE '!'", ["%$literal%"])
                            ->orWhereRaw("summary LIKE ? ESCAPE '!'", ["%$literal%"])
                            ->orWhereRaw("REPLACE(REGEXP_REPLACE(body, '<[^>]*>', ''), '&nbsp;', ' ') LIKE ? ESCAPE '!'", ["%$bodyLiteral%"])
                            ->orWhereHas('tags', fn ($tags) => $tags->whereRaw("knowledge_base_revision_tag.name LIKE ? ESCAPE '!'", ["%$literal%"]));
                    });
                }
            });
        if ($request->boolean('bookmarks')) {
            $query->whereHas('bookmarkedBy', fn ($q) => $q->where('users.id', $request->user()->id));
        }
        if ($search !== '') {
            $query->orderByDesc(KnowledgeBaseRevision::selectRaw("CASE WHEN title LIKE ? ESCAPE '!' THEN 1 ELSE 0 END", ["%$literal%"])
                ->whereColumn('id', 'knowledge_base_articles.published_revision_id'));
        }
        $articles = $query->orderByDesc(KnowledgeBaseRevision::select('reviewed_at')->whereColumn('id', 'knowledge_base_articles.published_revision_id'))
            ->orderByDesc('id')->paginate(20)->withQueryString()
            ->through(fn ($article) => $this->summary($article, $article->publishedRevision));

        return Inertia::render('KnowledgeBase/Index', [
            'articles' => $articles, 'filters' => Arr::except($filters, 'page'), ...$this->taxonomy(),
        ]);
    }

    public function manage(KnowledgeBaseFilterRequest $request): Response
    {
        $this->authorize('create', KnowledgeBaseArticle::class);
        $user = $request->user();
        $query = KnowledgeBaseArticle::query()->with(['currentRevision.tags', 'publishedRevision.tags']);
        if (! app(PermissionService::class)->userHasPermission($user, 'knowledge_base.edit_all')) {
            $query->where(function (Builder $q) use ($user): void {
                $q->where('owner_id', $user->id);
                if ($user->can('reviewAny', KnowledgeBaseArticle::class)) {
                    $q->orWhereNotNull('published_revision_id')
                        ->orWhereHas('currentRevision', fn ($revision) => $revision->where('status', 'pending'));
                }
            });
        }
        $request->boolean('archived') ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
        $articles = $query->latest()->orderByDesc('id')->paginate(20)->withQueryString()->through(function ($article) use ($user): array {
            $revision = $user->can('inspect', $article) || $article->currentRevision->status === 'pending'
                ? $article->currentRevision : $article->publishedRevision;

            return $this->summary($article, $revision);
        });

        return Inertia::render('KnowledgeBase/Manage', ['articles' => $articles, 'archived' => $request->boolean('archived'), 'reviewQueue' => false]);
    }

    public function reviewQueue(Request $request): Response
    {
        $this->authorize('reviewAny', KnowledgeBaseArticle::class);
        $articles = KnowledgeBaseArticle::query()->whereNull('archived_at')
            ->whereHas('currentRevision', fn ($q) => $q->where('status', 'pending'))
            ->with('currentRevision.tags')->orderBy('updated_at')->orderBy('id')->paginate(20)
            ->through(fn ($article) => $this->summary($article, $article->currentRevision));

        return Inertia::render('KnowledgeBase/Manage', ['articles' => $articles, 'archived' => false, 'reviewQueue' => true]);
    }

    public function show(Request $request, KnowledgeBaseArticle $article): Response
    {
        abort_unless($request->user()->can('view', $article), 404);

        return $this->showRevision($request, $article, $article->publishedRevision);
    }

    public function revision(Request $request, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision): Response
    {
        abort_unless($request->user()->can('viewRevision', [$article, $revision]), 404);

        return $this->showRevision($request, $article, $revision);
    }

    private function showRevision(Request $request, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision): Response
    {
        $user = $request->user();
        $current = $article->current_revision_id === $revision->id;
        $editable = $user->can('update', $article);
        $reviewable = $user->can('review', $article);
        $revision->load(['tags', 'attachments', 'author', 'reviewer']);

        return Inertia::render('KnowledgeBase/Show', [
            'article' => [
                'id' => $article->id, 'archived' => $article->archived_at !== null,
                'published_revision_id' => $article->published_revision_id,
                'base_revision_id' => ($editable || $reviewable || $user->can('archive', $article)) ? $article->current_revision_id : $revision->id,
                'bookmarked' => $article->bookmarkedBy()->where('users.id', $user->id)->exists(),
                'restricted' => $article->is_restricted,
            ],
            'audience' => $this->audienceNames($article, $user),
            'revision' => $this->revisionData($revision),
            'html' => $this->content->sanitize($revision->body),
            'abilities' => [
                'edit' => $editable, 'history' => $user->can('inspect', $article),
                'submit' => $current && $editable && $revision->status === 'draft',
                'publish' => $current && $editable && $reviewable && $revision->status === 'draft' && $revision->created_by === $user->id,
                'review' => $current && $reviewable && $revision->status === 'pending',
                'withdraw' => $current && $editable && $revision->status === 'pending',
                'restore' => $editable && $article->currentRevision->status !== 'pending',
                'archive' => $user->can('archive', $article),
                'bookmark' => $user->can('view', $article),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', KnowledgeBaseArticle::class);

        return Inertia::render('KnowledgeBase/Editor', ['articleId' => null, 'revision' => null, ...$this->taxonomy(true), ...$this->audienceOptions()]);
    }

    public function edit(Request $request, KnowledgeBaseArticle $article): Response
    {
        abort_unless($request->user()->can('update', $article), 404);
        $revision = $article->currentRevision->load(['tags', 'attachments', 'author', 'reviewer']);

        return Inertia::render('KnowledgeBase/Editor', [
            'articleId' => $article->id, 'revision' => $this->revisionData($revision),
            ...$this->taxonomy(true, $revision), ...$this->audienceOptions($article),
        ]);
    }

    public function store(SaveKnowledgeBaseArticleRequest $request): RedirectResponse
    {
        $article = $this->service->save($request->user(), null, $request->validated(), $request->file('attachments', []));

        return redirect()->route('knowledge-base.edit', $article)->with('message', 'Draft saved.')->with('type', 'success');
    }

    public function update(SaveKnowledgeBaseArticleRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        $this->service->save($request->user(), $article, $request->validated(), $request->file('attachments', []));

        return redirect()->route('knowledge-base.edit', $article)->with('message', 'Draft saved.')->with('type', 'success');
    }

    public function history(Request $request, KnowledgeBaseArticle $article): Response
    {
        abort_unless($request->user()->can('inspect', $article), 404);

        return Inertia::render('KnowledgeBase/History', [
            'articleId' => $article->id,
            'revisions' => $article->revisions()->with(['tags', 'author', 'reviewer'])->orderByDesc('number')->paginate(20)
                ->through(fn ($revision) => $this->revisionData($revision, false)),
        ]);
    }

    public function restore(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision): RedirectResponse
    {
        $this->service->restore($request->user(), $article, $revision, $request->integer('base_revision_id'));

        return redirect()->route('knowledge-base.edit', $article)->with('message', 'Revision restored as a new draft.')->with('type', 'success');
    }

    public function archive(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        $this->service->archive($request->user(), $article, $request->integer('base_revision_id'), true);

        return $this->redirectWithFlash('knowledge-base.manage', 'Article archived. History is preserved.');
    }

    public function unarchive(KnowledgeBaseTransitionRequest $request, KnowledgeBaseArticle $article): RedirectResponse
    {
        $this->service->archive($request->user(), $article, $request->integer('base_revision_id'), false);

        return $this->redirectWithFlash('knowledge-base.manage', 'Article unarchived.');
    }

    /**
     * The article's current readers plus the roles and users an author can tick.
     *
     * @return array<string, mixed>
     */
    private function audienceOptions(?KnowledgeBaseArticle $article = null): array
    {
        $rows = $article?->audiences()->get(['user_id', 'role']) ?? collect();
        $userIds = $rows->pluck('user_id')->filter()->values();
        $counts = User::query()->active()->where('is_approved', true)->selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');

        return [
            'audience' => [
                'restricted' => (bool) $article?->is_restricted,
                'roles' => $rows->pluck('role')->filter()->values(),
                'user_ids' => $userIds,
            ],
            'audienceRoles' => collect(config('permissions.roles'))->values()
                ->map(fn (string $role): array => ['name' => $role, 'count' => (int) $counts->get($role, 0)]),
            'audienceUsers' => User::query()
                ->where(fn (Builder $users) => $users->active()->where('is_approved', true))
                ->orWhereIn('id', $userIds)
                ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'role'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role])->values(),
        ];
    }

    /**
     * Who a restricted article is addressed to, shown only to people who manage it.
     *
     * @return array{roles: list<string>, users: list<string>}|null
     */
    private function audienceNames(KnowledgeBaseArticle $article, User $user): ?array
    {
        if (! $article->is_restricted || ! ($user->can('inspect', $article) || $user->can('viewRestricted', KnowledgeBaseArticle::class))) {
            return null;
        }
        $rows = $article->audiences()->with('user:id,first_name,middle_name,last_name')->get();

        return [
            'roles' => $rows->pluck('role')->filter()->sort()->values()->all(),
            'users' => $rows->map(fn ($row) => $row->user?->name)->filter()->sort()->values()->all(),
        ];
    }

    private function taxonomy(bool $activeOnly = false, ?KnowledgeBaseRevision $revision = null): array
    {
        return [
            'categories' => KnowledgeBaseCategory::query()->when($activeOnly, fn ($q) => $q->where('is_active', true)->orWhere('id', $revision?->category_id))->orderBy('name')->get(['id', 'name', 'is_active']),
            'tags' => KnowledgeBaseTag::query()->when($activeOnly, fn ($q) => $q->where('is_active', true)->orWhereIn('id', $revision?->tags->modelKeys() ?? []))->orderBy('name')->get(['id', 'name', 'is_active']),
            'types' => KnowledgeBaseRevision::TYPES,
        ];
    }

    private function summary(KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision): array
    {
        return [
            'id' => $article->id, 'revision_id' => $revision->id,
            'title' => $revision->title, 'summary' => $revision->summary,
            'type' => $revision->type, 'category_name' => $revision->category_name,
            'tags' => $revision->tags->map(fn ($tag) => ['id' => $tag->id, 'name' => $tag->pivot->name]),
            'status' => $revision->status, 'published_at' => $revision->reviewed_at?->toIso8601String(),
            'archived' => $article->archived_at !== null, 'bookmarked' => (bool) ($article->bookmarked ?? false),
            'restricted' => $article->is_restricted,
        ];
    }

    private function revisionData(KnowledgeBaseRevision $revision, bool $includeBody = true): array
    {
        return [
            'id' => $revision->id, 'number' => $revision->number, 'title' => $revision->title,
            'summary' => $revision->summary, 'type' => $revision->type,
            'category_id' => $revision->category_id, 'category_name' => $revision->category_name,
            'status' => $revision->status, 'review_reason' => $revision->review_reason,
            'created_at' => $revision->created_at->toIso8601String(),
            'reviewed_at' => $revision->reviewed_at?->toIso8601String(),
            'author' => $revision->author ? trim($revision->author->first_name.' '.$revision->author->last_name) : 'Former user',
            'reviewer' => $revision->reviewer ? trim($revision->reviewer->first_name.' '.$revision->reviewer->last_name) : null,
            'tags' => $revision->tags->map(fn ($tag) => ['id' => $tag->id, 'name' => $tag->pivot->name]),
            ...($includeBody ? [
                'body' => $revision->body,
                'attachments' => $revision->attachments->map(fn ($file) => [
                    'id' => $file->id, 'name' => $file->original_name, 'mime_type' => $file->mime_type, 'size' => $file->size,
                    'url' => route('knowledge-base.attachments.show', [$revision->article_id, $revision->id, $file->id]),
                    'download_url' => route('knowledge-base.attachments.show', [$revision->article_id, $revision->id, $file->id, 'download' => 1]),
                ]),
            ] : []),
        ];
    }
}
