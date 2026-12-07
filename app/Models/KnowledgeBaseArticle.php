<?php

namespace App\Models;

use Database\Factories\KnowledgeBaseArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class KnowledgeBaseArticle extends Model
{
    /** @use HasFactory<KnowledgeBaseArticleFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = ['owner_id', 'current_revision_id', 'published_revision_id', 'archived_at', 'archived_by'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseRevision::class, 'current_revision_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseRevision::class, 'published_revision_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(KnowledgeBaseRevision::class, 'article_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(KnowledgeBaseAttachment::class, 'article_id');
    }

    public function bookmarkedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'knowledge_base_bookmarks', 'article_id', 'user_id')->withTimestamps();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereNotNull('published_revision_id');
    }
}
