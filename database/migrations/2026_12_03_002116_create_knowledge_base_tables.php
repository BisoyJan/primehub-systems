<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['knowledge_base_categories', 'knowledge_base_tags'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('knowledge_base_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('current_revision_id')->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_base_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('knowledge_base_articles');
            $table->unsignedInteger('number');
            $table->string('title', 200);
            $table->string('summary', 500)->nullable();
            $table->longText('body');
            $table->string('type', 30);
            $table->foreignId('category_id')->nullable()->constrained('knowledge_base_categories');
            $table->string('category_name', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->unique(['article_id', 'number']);
        });

        Schema::table('knowledge_base_articles', function (Blueprint $table) {
            $table->foreign('current_revision_id', 'kb_current_revision_fk')->references('id')->on('knowledge_base_revisions');
            $table->foreign('published_revision_id', 'kb_published_revision_fk')->references('id')->on('knowledge_base_revisions');
        });

        Schema::create('knowledge_base_revision_tag', function (Blueprint $table) {
            $table->foreignId('revision_id')->constrained('knowledge_base_revisions')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('knowledge_base_tags');
            $table->string('name', 100);
            $table->timestamps();
            $table->primary(['revision_id', 'tag_id']);
        });

        Schema::create('knowledge_base_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('knowledge_base_articles');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->unique();
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        Schema::create('knowledge_base_revision_attachment', function (Blueprint $table) {
            $table->foreignId('revision_id')->constrained('knowledge_base_revisions')->cascadeOnDelete();
            $table->foreignId('attachment_id')->constrained('knowledge_base_attachments');
            $table->timestamps();
            $table->primary(['revision_id', 'attachment_id'], 'kb_revision_attachment_pk');
        });

        Schema::create('knowledge_base_bookmarks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained('knowledge_base_articles')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'article_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_base_bookmarks');
        Schema::dropIfExists('knowledge_base_revision_attachment');
        Schema::dropIfExists('knowledge_base_attachments');
        Schema::dropIfExists('knowledge_base_revision_tag');
        Schema::table('knowledge_base_articles', function (Blueprint $table) {
            $table->dropForeign('kb_current_revision_fk');
            $table->dropForeign('kb_published_revision_fk');
        });
        Schema::dropIfExists('knowledge_base_revisions');
        Schema::dropIfExists('knowledge_base_articles');
        Schema::dropIfExists('knowledge_base_tags');
        Schema::dropIfExists('knowledge_base_categories');
    }
};
