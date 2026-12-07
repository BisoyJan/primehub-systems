<?php

namespace App\Policies;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseRevision;
use App\Models\User;
use App\Services\PermissionService;

class KnowledgeBaseArticlePolicy
{
    public function __construct(private PermissionService $permissions) {}

    private function has(User $user, string $action): bool
    {
        return $user->is_approved && $this->permissions->userHasPermission($user, 'knowledge_base.'.$action);
    }

    public function viewAny(User $user): bool
    {
        return $this->has($user, 'view');
    }

    public function view(User $user, KnowledgeBaseArticle $article): bool
    {
        return $this->viewAny($user) && ! $article->archived_at && $article->published_revision_id !== null
            && ($this->viewRestricted($user) || $article->isReadableBy($user));
    }

    /**
     * Roles that approve or edit every article can always read restricted ones.
     */
    public function viewRestricted(User $user): bool
    {
        return $this->has($user, 'approve') || $this->has($user, 'edit_all');
    }

    public function create(User $user): bool
    {
        return $this->has($user, 'create');
    }

    public function inspect(User $user, KnowledgeBaseArticle $article): bool
    {
        return $this->has($user, 'edit_all')
            || ($article->owner_id === $user->id && $this->has($user, 'edit'));
    }

    public function update(User $user, KnowledgeBaseArticle $article): bool
    {
        return ! $article->archived_at && $this->inspect($user, $article);
    }

    public function reviewAny(User $user): bool
    {
        return $this->has($user, 'approve');
    }

    public function review(User $user, KnowledgeBaseArticle $article): bool
    {
        return ! $article->archived_at && $this->reviewAny($user);
    }

    public function viewRevision(User $user, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision): bool
    {
        if ($revision->article_id !== $article->id) {
            return false;
        }

        return $this->inspect($user, $article)
            || ($this->view($user, $article) && $article->published_revision_id === $revision->id)
            || ($this->reviewAny($user) && $revision->submitted_at !== null
                && (! $article->archived_at || $this->archive($user, $article)));
    }

    public function archive(User $user, KnowledgeBaseArticle $article): bool
    {
        return $this->has($user, 'archive');
    }

    public function manageTaxonomy(User $user): bool
    {
        return $this->has($user, 'manage_taxonomy');
    }
}
