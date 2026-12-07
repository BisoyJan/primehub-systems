<?php

namespace Database\Factories;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeBaseRevision>
 */
class KnowledgeBaseRevisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'article_id' => KnowledgeBaseArticle::factory(),
            'number' => 1,
            'title' => fake()->sentence(),
            'summary' => fake()->sentence(),
            'body' => fake()->paragraph(),
            'type' => 'how_to',
            'created_by' => User::factory(),
            'status' => 'draft',
        ];
    }
}
