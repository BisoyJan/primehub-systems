<?php

namespace App\Models;

use Database\Factories\KnowledgeBaseRevisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class KnowledgeBaseRevision extends Model
{
    /** @use HasFactory<KnowledgeBaseRevisionFactory> */
    use HasFactory, LogsActivity;

    public const TYPES = ['faq' => 'FAQ', 'how_to' => 'How-to guide', 'troubleshooting' => 'Troubleshooting', 'documentation' => 'Documentation'];

    protected $fillable = [
        'article_id', 'number', 'title', 'summary', 'body', 'type', 'category_id',
        'category_name', 'created_by', 'status', 'submitted_by', 'submitted_at',
        'reviewed_by', 'reviewed_at', 'review_reason',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['body'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseArticle::class, 'article_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeBaseTag::class, 'knowledge_base_revision_tag', 'revision_id', 'tag_id')
            ->withPivot('name')->withTimestamps();
    }

    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeBaseAttachment::class, 'knowledge_base_revision_attachment', 'revision_id', 'attachment_id')
            ->withTimestamps();
    }
}
