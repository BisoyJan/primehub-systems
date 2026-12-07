<?php

namespace App\Services;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseCategory;
use App\Models\KnowledgeBaseRevision;
use App\Models\KnowledgeBaseTag;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class KnowledgeBaseService
{
    public function __construct(private KnowledgeBaseContentService $content, private NotificationService $notifications) {}

    public function save(User $user, ?KnowledgeBaseArticle $article, array $data, array $uploads = []): KnowledgeBaseArticle
    {
        $body = $this->content->sanitize($data['body']);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Write the article content.']);
        }
        $written = [];
        try {
            return (new KnowledgeBaseArticle)->getConnection()->transaction(function () use ($user, $article, $data, $body, $uploads, &$written): KnowledgeBaseArticle {
                if ($article) {
                    $article = $this->lock($article, (int) $data['base_revision_id']);
                    Gate::forUser($user)->authorize('update', $article);
                    $this->assertEditable($article);
                } else {
                    Gate::forUser($user)->authorize('create', KnowledgeBaseArticle::class);
                    $article = KnowledgeBaseArticle::create(['owner_id' => $user->id]);
                }

                $ids = array_map('intval', $data['retained_attachment_ids']);
                if (count($ids) + count($uploads) > 10 || $article->attachments()->whereIn('id', $ids)->count() !== count($ids)) {
                    throw ValidationException::withMessages(['attachments' => 'Select at most 10 files belonging to this article.']);
                }
                foreach ($uploads as $file) {
                    $path = $file->store('knowledge-base/'.$article->id, 'local');
                    if ($path === false) {
                        throw new RuntimeException('Unable to store Knowledge Base attachment.');
                    }
                    $written[] = $path;
                    $ids[] = $article->attachments()->create([
                        'uploaded_by' => $user->id,
                        'file_path' => $path,
                        'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ])->id;
                }

                $revision = $article->revisions()->create([
                    'number' => $article->revisions()->max('number') + 1,
                    'title' => $data['title'],
                    'summary' => $data['summary'] ?? null,
                    'body' => $body,
                    'type' => $data['type'],
                    'category_id' => $data['category_id'] ?? null,
                    'category_name' => isset($data['category_id']) ? KnowledgeBaseCategory::findOrFail($data['category_id'])->name : null,
                    'created_by' => $user->id,
                    'status' => 'draft',
                ]);
                $revision->tags()->sync(KnowledgeBaseTag::whereIn('id', $data['tag_ids'])->get()
                    ->mapWithKeys(fn ($tag) => [$tag->id => ['name' => $tag->name]])->all());
                $revision->attachments()->sync($ids);
                $article->update(['current_revision_id' => $revision->id]);

                return $article;
            });
        } catch (Throwable $exception) {
            foreach ($written as $path) {
                if (! Storage::disk('local')->delete($path)) {
                    Log::error('Knowledge Base rollback could not delete upload', ['path' => $path]);
                }
            }
            if (! $exception instanceof ValidationException) {
                Log::error('Knowledge Base save failed', ['exception' => $exception]);
            }
            throw $exception;
        }
    }

    public function transition(User $user, KnowledgeBaseArticle $article, int $base, string $action, ?string $reason = null): void
    {
        $article->getConnection()->transaction(function () use ($user, $article, $base, $action, $reason): void {
            $article = $this->lock($article, $base);
            $revision = $article->currentRevision;
            $ability = in_array($action, ['approve', 'reject', 'publish'], true) ? 'review' : 'update';
            Gate::forUser($user)->authorize($ability, $article);
            if ($action === 'publish') {
                Gate::forUser($user)->authorize('update', $article);
                if ($revision->created_by !== $user->id) {
                    throw ValidationException::withMessages(['workflow' => 'Submit this revision for review instead of self-publishing.']);
                }
            }
            $expected = in_array($action, ['submit', 'publish'], true) ? 'draft' : 'pending';
            if ($revision->status !== $expected) {
                throw ValidationException::withMessages(['workflow' => 'This revision has changed state. Reload before continuing.']);
            }
            if ($action === 'submit') {
                $revision->update(['status' => 'pending', 'submitted_by' => $user->id, 'submitted_at' => now()]);
                $this->notifications->notifyKnowledgeBaseSubmission($revision, $user);
            } elseif (in_array($action, ['approve', 'publish'], true)) {
                $revision->update([
                    'status' => 'approved',
                    'submitted_by' => $revision->submitted_by ?? $user->id,
                    'submitted_at' => $revision->submitted_at ?? now(),
                    'reviewed_by' => $user->id, 'reviewed_at' => now(),
                ]);
                $article->update(['published_revision_id' => $revision->id]);
                $this->notifications->notifyKnowledgeBaseReview($revision, $user, 'approved');
            } elseif ($action === 'reject') {
                if (! is_string($reason) || trim($reason) === '') {
                    throw ValidationException::withMessages(['reason' => 'Enter a rejection reason.']);
                }
                $revision->update(['status' => 'rejected', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_reason' => $reason]);
                $this->notifications->notifyKnowledgeBaseReview($revision, $user, 'rejected');
            } elseif ($action === 'withdraw') {
                $revision->update(['status' => 'withdrawn']);
                $this->copyDraft($article, $revision, $user);
            } else {
                throw new \InvalidArgumentException('Unsupported Knowledge Base transition.');
            }
        });
    }

    public function restore(User $user, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision, int $base): void
    {
        $article->getConnection()->transaction(function () use ($user, $article, $revision, $base): void {
            $article = $this->lock($article, $base);
            Gate::forUser($user)->authorize('update', $article);
            abort_unless($revision->article_id === $article->id, 404);
            $this->assertEditable($article);
            $this->copyDraft($article, $revision, $user);
        });
    }

    public function archive(User $user, KnowledgeBaseArticle $article, int $base, bool $archive): void
    {
        $article->getConnection()->transaction(function () use ($user, $article, $base, $archive): void {
            $article = $this->lock($article, $base);
            Gate::forUser($user)->authorize('archive', $article);
            if (($article->archived_at !== null) === $archive) {
                throw ValidationException::withMessages(['workflow' => 'The archival state has already changed. Reload this page.']);
            }
            $article->update(['archived_at' => $archive ? now() : null, 'archived_by' => $archive ? $user->id : null]);
        });
    }

    private function lock(KnowledgeBaseArticle $article, int $base): KnowledgeBaseArticle
    {
        $locked = KnowledgeBaseArticle::query()->lockForUpdate()->findOrFail($article->id);
        if ($locked->current_revision_id !== $base) {
            throw ValidationException::withMessages(['base_revision_id' => 'Another change was saved. Reload the article before continuing; your content has not been overwritten.']);
        }

        return $locked;
    }

    private function assertEditable(KnowledgeBaseArticle $article): void
    {
        if ($article->currentRevision?->status === 'pending') {
            throw ValidationException::withMessages(['workflow' => 'Withdraw the submitted revision before editing.']);
        }
    }

    private function copyDraft(KnowledgeBaseArticle $article, KnowledgeBaseRevision $source, User $user): void
    {
        $draft = $article->revisions()->create([
            ...$source->only(['title', 'summary', 'body', 'type', 'category_id', 'category_name']),
            'number' => $article->revisions()->max('number') + 1,
            'created_by' => $user->id, 'status' => 'draft',
        ]);
        $draft->tags()->sync($source->tags->mapWithKeys(fn ($tag) => [$tag->id => ['name' => $tag->pivot->name]])->all());
        $draft->attachments()->sync($source->attachments->modelKeys());
        $article->update(['current_revision_id' => $draft->id]);
    }
}
