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
        Schema::table('knowledge_base_articles', function (Blueprint $table) {
            $table->boolean('is_restricted')->default(false)->after('published_revision_id');
        });

        Schema::create('knowledge_base_audiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('knowledge_base_articles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('role', 30)->nullable();
            $table->timestamps();
            $table->unique(['article_id', 'user_id']);
            $table->unique(['article_id', 'role']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_base_audiences');

        Schema::table('knowledge_base_articles', function (Blueprint $table) {
            $table->dropColumn('is_restricted');
        });
    }
};
