<?php

namespace Tests\Feature\KnowledgeBase;

use App\Models\EmployeeSchedule;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseCategory;
use App\Models\KnowledgeBaseRevision;
use App\Models\KnowledgeBaseTag;
use App\Models\Notification;
use App\Models\User;
use App\Services\KnowledgeBaseService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertMatchesRegularExpression('/^primehub_systems_testing(_test_\d+)?$/', config('database.connections.'.config('database.default').'.database'),
            'Database-refresh tests require the dedicated testing database.');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Mail::fake();
    }

    private function user(string $role = 'HR'): User
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        if (in_array($role, ['Agent', 'Team Lead'], true)) {
            EmployeeSchedule::factory()->create(['user_id' => $user->id]);
        }

        return $user;
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Reset your workstation', 'summary' => 'A practical guide.',
            'body' => 'Restart safely', 'type' => 'how_to', 'category_id' => null,
            'tag_ids' => [], 'retained_attachment_ids' => [],
        ], $overrides);
    }

    private function draft(User $owner, array $data = [], array $files = []): KnowledgeBaseArticle
    {
        return app(KnowledgeBaseService::class)->save($owner, null, $this->data($data), $files)->fresh();
    }

    private function publish(KnowledgeBaseArticle $article, User $owner, User $reviewer): KnowledgeBaseArticle
    {
        $service = app(KnowledgeBaseService::class);
        $service->transition($owner, $article, $article->current_revision_id, 'submit');
        $service->transition($reviewer, $article, $article->current_revision_id, 'approve');

        return $article->fresh();
    }

    #[Test]
    public function guests_and_unapproved_users_cannot_access_the_library(): void
    {
        $this->get(route('knowledge-base.index'))->assertRedirect(route('login'));
        $user = User::factory()->create(['is_approved' => false]);
        $this->actingAs($user)->get(route('knowledge-base.index'))->assertRedirect();
    }

    #[Test]
    public function agents_without_a_schedule_still_follow_the_existing_setup_requirement(): void
    {
        $user = User::factory()->create(['role' => 'Agent', 'is_approved' => true]);
        $this->actingAs($user)->get(route('knowledge-base.index'))->assertRedirect(route('schedule-setup'));
    }

    #[Test]
    public function multipart_forms_can_omit_empty_arrays(): void
    {
        $owner = $this->user();
        $data = $this->data();
        unset($data['tag_ids'], $data['retained_attachment_ids']);
        $this->actingAs($owner)->post(route('knowledge-base.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('knowledge_base_articles', 1);
    }

    #[Test]
    public function rich_text_is_sanitized_on_save_and_search_matches_text_not_markup(): void
    {
        $owner = $this->user('IT');
        $this->actingAs($owner)->post(route('knowledge-base.store'), $this->data([
            'body' => '<div style="color: rgb(255, 0, 0); position: fixed;" onclick="steal()">Restart the <b>router</b> &amp; modem</div><script>alert(1)</script>',
        ]))->assertSessionHasNoErrors();
        $article = KnowledgeBaseArticle::firstOrFail();
        $clean = '<div style="color: rgb(255, 0, 0);">Restart the <b>router</b> &amp; modem</div>';
        $this->assertSame($clean, $article->currentRevision->body);
        app(KnowledgeBaseService::class)->transition($owner, $article, $article->current_revision_id, 'publish');

        $this->actingAs($this->user('Agent'))->get(route('knowledge-base.show', $article))
            ->assertInertia(fn (Assert $page) => $page->where('html', $clean));
        $this->get(route('knowledge-base.index', ['search' => 'the ROUTER & modem']))
            ->assertInertia(fn (Assert $page) => $page->has('articles.data', 1));
        foreach (['rgb', 'div', 'style'] as $markup) {
            $this->get(route('knowledge-base.index', ['search' => $markup]))
                ->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
        }
    }

    #[Test]
    public function drafts_and_private_files_never_leak_to_readers(): void
    {
        $author = $this->user();
        $article = $this->draft($author, [], [UploadedFile::fake()->image('private.png')]);
        $revision = $article->currentRevision;
        $file = $revision->attachments->first();
        $reader = $this->user('Agent');
        $this->actingAs($reader)->get(route('knowledge-base.index', ['search' => 'Reset']))
            ->assertInertia(fn (Assert $page) => $page->component('KnowledgeBase/Index', false)->has('articles.data', 0));
        $this->get(route('knowledge-base.show', $article))->assertNotFound();
        $this->get(route('knowledge-base.revisions.show', [$article, $revision]))->assertNotFound();
        $this->get(route('knowledge-base.history', $article))->assertNotFound();
        $this->get(route('knowledge-base.attachments.show', [$article, $revision, $file]))->assertNotFound();
        $this->put(route('knowledge-base.bookmarks.store', $article))->assertNotFound();
        $this->get(route('knowledge-base.create'))->assertForbidden();
    }

    #[Test]
    public function publication_is_atomic_and_rejected_changes_leave_the_live_revision_untouched(): void
    {
        $owner = $this->user();
        $reviewer = $this->user('IT');
        $article = $this->publish($this->draft($owner), $owner, $reviewer);
        $live = $article->published_revision_id;
        $reader = $this->user('Agent');
        $this->actingAs($owner)->put(route('knowledge-base.update', $article), $this->data([
            'base_revision_id' => $live, 'title' => 'Secret replacement',
        ]))->assertSessionHasNoErrors();
        $article->refresh();
        $pending = $article->current_revision_id;
        $this->post(route('knowledge-base.submit', $article), ['base_revision_id' => $pending])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('knowledge-base.show', $article))
            ->assertInertia(fn (Assert $page) => $page->component('KnowledgeBase/Show', false)->where('revision.title', 'Reset your workstation'));
        $this->get(route('knowledge-base.index', ['search' => 'Secret replacement']))
            ->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
        $this->actingAs($reviewer)->post(route('knowledge-base.reject', $article), ['base_revision_id' => $pending])
            ->assertSessionHasErrors('reason');
        $this->post(route('knowledge-base.reject', $article), ['base_revision_id' => $pending, 'reason' => 'Clarify the steps.'])
            ->assertSessionHasNoErrors();
        $this->assertSame($live, $article->fresh()->published_revision_id);
        $this->assertDatabaseHas('knowledge_base_revisions', ['id' => $pending, 'status' => 'rejected']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    #[Test]
    public function pending_revisions_are_locked_and_withdrawal_creates_a_new_draft(): void
    {
        $owner = $this->user();
        $article = $this->draft($owner);
        $base = $article->current_revision_id;
        $this->actingAs($owner)->post(route('knowledge-base.submit', $article), ['base_revision_id' => $base])->assertSessionHasNoErrors();
        $this->put(route('knowledge-base.update', $article), $this->data(['base_revision_id' => $base]))
            ->assertSessionHasErrors('workflow');
        $this->post(route('knowledge-base.withdraw', $article), ['base_revision_id' => $base])->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertNotSame($base, $article->current_revision_id);
        $this->assertSame('draft', $article->currentRevision->status);
        $this->assertDatabaseHas('knowledge_base_revisions', ['id' => $base, 'status' => 'withdrawn']);
        $this->put(route('knowledge-base.update', $article), $this->data(['base_revision_id' => $base]))
            ->assertSessionHasErrors('base_revision_id');
    }

    #[Test]
    public function it_can_edit_other_authors_while_peers_cannot_and_hr_cannot_publish(): void
    {
        $owner = $this->user();
        $article = $this->draft($owner);
        $peer = $this->user();
        $this->actingAs($peer)->get(route('knowledge-base.edit', $article))->assertNotFound();
        $this->put(route('knowledge-base.update', $article), $this->data(['base_revision_id' => $article->current_revision_id]))->assertForbidden();
        $this->get(route('knowledge-base.revisions.show', [$article, $article->current_revision_id]))->assertNotFound();
        $other = $this->user('IT');
        $this->actingAs($other)->get(route('knowledge-base.edit', $article))->assertOk();
        $this->get(route('knowledge-base.revisions.show', [$article, $article->current_revision_id]))->assertOk();
        $this->put(route('knowledge-base.update', $article), $this->data(['base_revision_id' => $article->current_revision_id, 'title' => 'Edited by IT']))
            ->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertSame('Edited by IT', $article->currentRevision->title);
        $this->assertSame($owner->id, $article->owner_id);
        $this->actingAs($owner)->post(route('knowledge-base.publish', $article), ['base_revision_id' => $article->current_revision_id])->assertForbidden();
        $this->post(route('knowledge-base.submit', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->actingAs($other)->get(route('knowledge-base.revisions.show', [$article, $article->current_revision_id]))->assertOk();
        $this->post(route('knowledge-base.approve', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->assertSame($article->current_revision_id, $article->fresh()->published_revision_id);
        $notifications = Notification::count();
        $this->post(route('knowledge-base.approve', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasErrors('workflow');
        $this->assertSame($notifications, Notification::count());
    }

    #[Test]
    public function approvers_can_publish_their_own_work_and_restore_without_republishing(): void
    {
        $owner = $this->user('IT');
        $article = $this->draft($owner, [], [UploadedFile::fake()->image('guide.png')]);
        $original = $article->currentRevision;
        $this->actingAs($owner)->post(route('knowledge-base.publish', $article), ['base_revision_id' => $original->id])->assertSessionHasNoErrors();
        $this->post(route('knowledge-base.revisions.restore', [$article, $original]), ['base_revision_id' => $original->id])->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertSame($original->id, $article->published_revision_id);
        $this->assertSame('draft', $article->currentRevision->status);
        $this->assertSame($original->attachments->modelKeys(), $article->currentRevision->attachments->modelKeys());
        $this->assertSame('approved', $original->fresh()->status);
    }

    #[Test]
    public function search_filters_bookmarks_and_archival_use_only_live_content(): void
    {
        $owner = $this->user('IT');
        $category = KnowledgeBaseCategory::factory()->create();
        $tag = KnowledgeBaseTag::factory()->create(['name' => 'Connectivity']);
        $article = $this->draft($owner, ['title' => '100% ready', 'category_id' => $category->id, 'tag_ids' => [$tag->id]]);
        app(KnowledgeBaseService::class)->transition($owner, $article, $article->current_revision_id, 'publish');
        $reader = $this->user('Agent');
        $this->actingAs($reader)->put(route('knowledge-base.bookmarks.store', $article))->assertSessionHasNoErrors();
        $this->put(route('knowledge-base.bookmarks.store', $article))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('knowledge_base_bookmarks', 1);
        $this->get(route('knowledge-base.index', ['search' => 'Connectivity', 'category_id' => $category->id, 'tag_id' => $tag->id, 'type' => 'how_to', 'bookmarks' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('articles.data', 1));
        $this->get(route('knowledge-base.index', ['search' => '%']))->assertInertia(fn (Assert $page) => $page->has('articles.data', 1));
        $this->get(route('knowledge-base.index', ['search' => '_']))->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
        $this->actingAs($owner)->post(route('knowledge-base.archive', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('knowledge-base.index', ['bookmarks' => 1]))->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
        $this->get(route('knowledge-base.show', $article))->assertNotFound();
        $this->actingAs($owner)->post(route('knowledge-base.unarchive', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('knowledge-base.show', $article))->assertOk();
    }

    #[Test]
    public function uploads_enforce_exact_count_size_and_type_limits_including_retained_files(): void
    {
        $owner = $this->user();
        $this->actingAs($owner)->post(route('knowledge-base.store'), $this->data(['attachments' => array_map(fn () => UploadedFile::fake()->image('image.png')->size(10240), range(1, 10)),
        ]))->assertSessionHasNoErrors();
        $article = KnowledgeBaseArticle::firstOrFail();
        $this->assertCount(10, $article->currentRevision->attachments);
        $this->put(route('knowledge-base.update', $article), $this->data([
            'base_revision_id' => $article->current_revision_id,
            'retained_attachment_ids' => $article->currentRevision->attachments->modelKeys(),
            'attachments' => [UploadedFile::fake()->image('extra.png')],
        ]))->assertSessionHasErrors('attachments');
        $this->post(route('knowledge-base.store'), $this->data(['attachments' => [UploadedFile::fake()->image('large.png')->size(10241)]]))
            ->assertSessionHasErrors('attachments.0');
        $this->post(route('knowledge-base.store'), $this->data(['attachments' => [UploadedFile::fake()->createWithContent('bad.svg', '<svg onload="alert(1)"/>')]]))
            ->assertSessionHasErrors('attachments.0');
        $this->post(route('knowledge-base.store'), $this->data(['attachments' => [UploadedFile::fake()->createWithContent('bad.png', '<?php echo "bad";')]]))
            ->assertSessionHasErrors('attachments.0');
    }

    #[Test]
    public function removed_files_are_retained_in_history_but_not_accessible_by_readers(): void
    {
        $owner = $this->user('IT');
        $article = $this->draft($owner, [], [UploadedFile::fake()->image('guide.png')]);
        $old = $article->currentRevision;
        $file = $old->attachments->first();
        app(KnowledgeBaseService::class)->transition($owner, $article, $old->id, 'publish');
        $this->actingAs($this->user('Agent'))->get(route('knowledge-base.attachments.show', [$article, $old, $file]))
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($owner)->put(route('knowledge-base.update', $article), $this->data(['base_revision_id' => $old->id]))->assertSessionHasNoErrors();
        $article->refresh();
        $this->post(route('knowledge-base.publish', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($file->file_path);
        $this->actingAs($this->user('Agent'))->get(route('knowledge-base.attachments.show', [$article, $old, $file]))->assertNotFound();
        $this->get(route('knowledge-base.attachments.show', [$article, $article->current_revision_id, $file]))->assertNotFound();
        $this->actingAs($owner)->get(route('knowledge-base.attachments.show', [$article, $old, $file]))->assertOk();
    }

    #[Test]
    public function blank_rich_text_rolls_back_article_and_new_uploads(): void
    {
        $owner = $this->user();
        $this->actingAs($owner)->post(route('knowledge-base.store'), $this->data([
            'body' => '<div><br></div><p>&nbsp;</p>',
            'attachments' => [UploadedFile::fake()->image('guide.png')],
        ]))->assertSessionHasErrors('body');
        $this->assertDatabaseCount('knowledge_base_articles', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('knowledge-base'));
    }

    #[Test]
    public function storage_failure_throws_and_rolls_back_instead_of_saving_a_broken_article(): void
    {
        $owner = $this->user();
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        try {
            $this->draft($owner, [], [UploadedFile::fake()->image('guide.png')]);
            $this->fail('A failed upload must not return success.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Unable to store Knowledge Base attachment.', $exception->getMessage());
        }
        $this->assertDatabaseCount('knowledge_base_articles', 0);
        $this->assertDatabaseCount('knowledge_base_attachments', 0);
    }

    #[Test]
    public function previewable_attachments_render_inline_while_other_files_download(): void
    {
        $owner = $this->user('IT');
        $article = $this->draft($owner, [], [
            UploadedFile::fake()->image('photo.png'),
            UploadedFile::fake()->createWithContent('guide.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"),
            UploadedFile::fake()->createWithContent('notes.txt', 'Restart the workstation.'),
        ]);
        $revision = $article->currentRevision;
        $files = $revision->attachments->keyBy('original_name');
        $url = fn (string $name, array $query = []): string => route('knowledge-base.attachments.show', array_merge([$article, $revision, $files[$name]], $query));
        $this->actingAs($owner);

        $this->get(route('knowledge-base.revisions.show', [$article, $revision]))
            ->assertInertia(fn (Assert $page) => $page->where('revision.attachments', fn ($attachments) => collect($attachments)->contains('download_url', $url('photo.png', ['download' => 1]))));
        $image = $this->get($url('photo.png'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('inline;', $image->headers->get('Content-Disposition'));
        $pdf = $this->get($url('guide.pdf'))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('inline;', $pdf->headers->get('Content-Disposition'));
        $download = $this->get($url('guide.pdf', ['download' => 1]))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString("frame-ancestors 'none'", $download->headers->get('Content-Security-Policy'));
        $text = $this->get($url('notes.txt'))->assertOk();
        $this->assertStringStartsWith('attachment;', $text->headers->get('Content-Disposition'));
    }

    #[Test]
    public function attachment_routes_reject_wrong_parent_and_missing_files(): void
    {
        $owner = $this->user('IT');
        $first = $this->draft($owner, [], [UploadedFile::fake()->image('guide.png')]);
        $second = $this->draft($owner);
        $revision = $first->currentRevision;
        $file = $revision->attachments->first();
        $this->actingAs($owner)->get(route('knowledge-base.attachments.show', [$second, $revision, $file]))->assertNotFound();
        Storage::disk('local')->delete($file->file_path);
        $this->get(route('knowledge-base.attachments.show', [$first, $revision, $file]))->assertNotFound();
    }

    #[Test]
    public function library_pagination_is_bounded_and_stable(): void
    {
        $owner = $this->user('IT');
        foreach (range(1, 21) as $number) {
            $article = KnowledgeBaseArticle::factory()->create(['owner_id' => $owner->id]);
            $revision = KnowledgeBaseRevision::factory()->create([
                'article_id' => $article->id, 'title' => 'Paged guide '.$number,
                'status' => 'approved', 'reviewed_at' => '2026-01-01 12:00:00',
            ]);
            $article->update(['current_revision_id' => $revision->id, 'published_revision_id' => $revision->id]);
        }
        $this->actingAs($owner)->get(route('knowledge-base.index', ['search' => 'Paged']))
            ->assertInertia(fn (Assert $page) => $page->has('articles.data', 20)->where('articles.data.0.title', 'Paged guide 21'));
        $this->get(route('knowledge-base.index', ['search' => 'Paged', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('articles.data', 1)->where('articles.data.0.title', 'Paged guide 1')
                ->where('filters.search', 'Paged')->missing('filters.page'));
    }

    #[Test]
    public function taxonomy_changes_do_not_rewrite_revision_labels(): void
    {
        $owner = $this->user('IT');
        $category = KnowledgeBaseCategory::factory()->create(['name' => 'Computers']);
        $tag = KnowledgeBaseTag::factory()->create(['name' => 'Hardware']);
        $article = $this->draft($owner, ['category_id' => $category->id, 'tag_ids' => [$tag->id]]);
        $this->actingAs($owner)->put(route('knowledge-base.taxonomy.update', ['categories', $category->id]), ['name' => 'Devices', 'is_active' => false])->assertSessionHasNoErrors();
        $this->put(route('knowledge-base.taxonomy.update', ['tags', $tag->id]), ['name' => 'Equipment', 'is_active' => false])->assertSessionHasNoErrors();
        $revision = $article->currentRevision;
        $this->assertSame('Computers', $revision->category_name);
        $this->assertSame('Hardware', $revision->tags->first()->pivot->name);
        $this->actingAs($this->user())->get(route('knowledge-base.taxonomy.index'))->assertForbidden();
    }

    #[Test]
    public function workflow_notifications_target_approvers_and_author_without_email(): void
    {
        $author = $this->user();
        $it = $this->user('IT');
        $admin = $this->user('Admin');
        $reader = $this->user('Agent');
        $article = $this->draft($author);
        $this->actingAs($author)->post(route('knowledge-base.submit', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notifications', ['user_id' => $it->id, 'title' => 'Knowledge Base review requested']);
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'title' => 'Knowledge Base review requested']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $reader->id]);
        $this->actingAs($it)->post(route('knowledge-base.approve', $article), ['base_revision_id' => $article->current_revision_id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notifications', ['user_id' => $author->id, 'title' => 'Knowledge Base article approved']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    #[Test]
    public function restricted_articles_are_readable_only_by_selected_readers_the_owner_and_approvers(): void
    {
        $owner = $this->user();
        $it = $this->user('IT');
        $member = $this->user('Agent');
        $lead = $this->user('Team Lead');
        $outsider = $this->user('Agent');
        $peer = $this->user();
        $this->actingAs($owner)->post(route('knowledge-base.store'), $this->data([
            'is_restricted' => true, 'audience_roles' => ['Team Lead'], 'audience_user_ids' => [$member->id],
            'attachments' => [UploadedFile::fake()->image('private.png')],
        ]))->assertSessionHasNoErrors();
        $article = $this->publish(KnowledgeBaseArticle::firstOrFail(), $owner, $it);
        $file = route('knowledge-base.attachments.show', [$article, $article->published_revision_id, $article->publishedRevision->attachments->first()]);

        foreach ([$member, $lead, $owner, $it] as $reader) {
            $this->actingAs($reader)->get(route('knowledge-base.index', ['search' => 'Reset']))
                ->assertInertia(fn (Assert $page) => $page->has('articles.data', 1)->where('articles.data.0.restricted', true));
            $this->get(route('knowledge-base.show', $article))->assertOk();
            $this->get($file)->assertOk();
        }
        foreach ([$outsider, $peer] as $reader) {
            $this->actingAs($reader)->get(route('knowledge-base.index', ['search' => 'Reset']))
                ->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
            $this->get(route('knowledge-base.show', $article))->assertNotFound();
            $this->get($file)->assertNotFound();
            $this->put(route('knowledge-base.bookmarks.store', $article))->assertNotFound();
        }
        $this->actingAs($member)->get(route('knowledge-base.show', $article))
            ->assertInertia(fn (Assert $page) => $page->where('article.restricted', true)->where('audience', null));
        $this->actingAs($owner)->get(route('knowledge-base.show', $article))
            ->assertInertia(fn (Assert $page) => $page->where('audience.roles', ['Team Lead'])->has('audience.users', 1));

        $article->audiences()->delete();
        $this->actingAs($member)->get(route('knowledge-base.show', $article))->assertNotFound();
        $this->actingAs($owner)->get(route('knowledge-base.show', $article))->assertOk();
    }

    #[Test]
    public function reader_changes_apply_on_save_without_review_and_notify_newly_selected_readers(): void
    {
        $service = app(KnowledgeBaseService::class);
        $owner = $this->user('IT');
        $member = $this->user('Agent');
        $outsider = $this->user('Agent');
        $article = $this->draft($owner);
        $service->transition($owner, $article, $article->current_revision_id, 'publish');
        $published = $article->refresh()->published_revision_id;
        $this->actingAs($outsider)->get(route('knowledge-base.show', $article))->assertOk();

        $this->actingAs($owner)->put(route('knowledge-base.update', $article), $this->data([
            'base_revision_id' => $article->current_revision_id, 'is_restricted' => true, 'audience_user_ids' => [$member->id],
        ]))->assertSessionHasNoErrors();
        $this->assertSame($published, $article->refresh()->published_revision_id);
        $this->actingAs($outsider)->get(route('knowledge-base.show', $article))->assertNotFound();
        $this->actingAs($member)->get(route('knowledge-base.show', $article))->assertOk();
        $shared = ['user_id' => $member->id, 'title' => 'Knowledge Base article shared with you'];
        $this->assertSame(1, Notification::where($shared)->count());

        $service->transition($owner, $article, $article->current_revision_id, 'publish');
        $this->assertSame(2, Notification::where($shared)->count());
        $this->assertDatabaseMissing('notifications', ['user_id' => $outsider->id]);

        $this->actingAs($owner)->put(route('knowledge-base.update', $article), $this->data([
            'base_revision_id' => $article->refresh()->current_revision_id, 'is_restricted' => false, 'audience_user_ids' => [$member->id],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('knowledge_base_audiences', 0);
        $this->actingAs($outsider)->get(route('knowledge-base.show', $article))->assertOk();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    #[Test]
    public function restricted_articles_require_a_valid_reader_selection(): void
    {
        $unapproved = User::factory()->create(['is_approved' => false]);
        $this->actingAs($this->user())->post(route('knowledge-base.store'), $this->data(['is_restricted' => true]))
            ->assertSessionHasErrors('is_restricted');
        $this->post(route('knowledge-base.store'), $this->data(['is_restricted' => true, 'audience_roles' => ['Owner']]))
            ->assertSessionHasErrors('audience_roles.0');
        $this->post(route('knowledge-base.store'), $this->data(['is_restricted' => true, 'audience_user_ids' => [$unapproved->id]]))
            ->assertSessionHasErrors('audience_user_ids');
        $this->assertDatabaseCount('knowledge_base_articles', 0);
    }
}
