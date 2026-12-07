<?php

namespace Tests\Unit\Policies;

use App\Models\KnowledgeBaseArticle;
use App\Models\User;
use App\Policies\KnowledgeBaseArticlePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KnowledgeBaseArticlePolicyTest extends TestCase
{
    public static function roles(): array
    {
        return [
            ['Super Admin', true, true, true], ['Admin', true, true, true],
            ['IT', true, true, true], ['HR', true, false, false],
            ['Team Lead', true, false, false], ['Agent', false, false, false],
            ['Utility', false, false, false],
        ];
    }

    #[Test]
    #[DataProvider('roles')]
    public function permissions_match_the_confirmed_role_matrix(string $role, bool $write, bool $editAll, bool $approve): void
    {
        $user = new User(['role' => $role, 'is_approved' => true]);
        $user->id = 3;
        $article = new KnowledgeBaseArticle(['owner_id' => 3, 'published_revision_id' => 1]);
        $policy = app(KnowledgeBaseArticlePolicy::class);
        $this->assertTrue($policy->view($user, $article));
        $this->assertSame($write, $policy->create($user));
        $this->assertSame($write, $policy->update($user, $article));
        $article->owner_id = 4;
        $this->assertSame($editAll, $policy->update($user, $article));
        $this->assertSame($approve, $policy->review($user, $article));
        $this->assertSame($approve, $policy->manageTaxonomy($user));
        $this->assertSame($approve, $policy->archive($user, $article));
        $article->archived_at = now();
        $this->assertFalse($policy->view($user, $article));
        $this->assertFalse($policy->update($user, $article));
        $this->assertFalse($policy->review($user, $article));
    }
}
