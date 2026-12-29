<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class IssueCommentTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    public function test_public_replies_and_internal_notes_have_separate_audiences(): void
    {
        $staff = User::factory()->staff()->create();
        $issue = Issue::factory()->create(['assigned_to' => $staff->id, 'status' => 'assigned']);
        $url = "/api/v1/issues/{$issue->id}/comments";

        $this->signInAs($issue->reporter);
        $public = $this->postJson($url, ['body' => 'The light still flickers.'])->assertCreated()
            ->assertJsonPath('author.id', $issue->reporter_id)->assertJsonMissingPath('author.email')
            ->assertJsonPath('is_internal', false)->assertJsonPath('parent_id', null)->json('id');
        $this->postJson($url, ['body' => 'Private', 'is_internal' => true])->assertForbidden();

        $this->signInAs($staff);
        $private = $this->postJson($url, ['body' => 'Internal checklist', 'is_internal' => true])
            ->assertCreated()->assertJsonPath('is_internal', true)->json('id');
        $this->postJson($url, ['body' => 'We will check it.', 'parent_id' => $public])
            ->assertCreated()->assertJsonPath('author.id', $staff->id)->assertJsonPath('parent_id', $public);

        $this->signInAs(User::factory()->admin()->create());
        $this->postJson($url, ['body' => 'Order parts', 'is_internal' => true, 'parent_id' => $private])
            ->assertCreated()->assertJsonPath('parent_id', $private);
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.1.body', 'Internal checklist')->assertJsonPath('data.3.author.role', 'admin');

        $this->signInAs($issue->reporter);
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $public)->assertJsonPath('data.1.parent_id', $public)
            ->assertJsonMissingPath('data.1.author.email')->assertDontSee('Internal checklist')->assertDontSee('Order parts');
        $this->postJson($url, ['body' => 'Reply', 'parent_id' => $private])->assertNotFound();
        $this->assertDatabaseCount('comments', 4);
    }

    public function test_guests_and_unrelated_users_cannot_read_or_post_comments(): void
    {
        $issue = Issue::factory()->create();
        $url = "/api/v1/issues/{$issue->id}/comments";
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url, ['body' => 'Hello'])->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $other) {
            $this->signInAs($other);
            $this->getJson($url)->assertForbidden();
            $this->postJson($url, ['body' => 'Hello'])->assertForbidden();
        }
        $this->assertDatabaseEmpty('comments');
    }

    public function test_replies_must_share_the_parent_issue_and_visibility(): void
    {
        $admin = User::factory()->admin()->create();
        $this->signInAs($admin);
        $issue = Issue::factory()->create();
        $url = "/api/v1/issues/{$issue->id}/comments";
        $public = Comment::factory()->create(['issue_id' => $issue->id, 'user_id' => $admin->id]);
        $other = Comment::factory()->create(['user_id' => $admin->id]);

        $this->postJson($url, ['body' => 'Reply', 'parent_id' => $public->id, 'is_internal' => true])->assertNotFound();
        $this->postJson($url, ['body' => 'Reply', 'parent_id' => $other->id])->assertNotFound();
        $this->assertDatabaseCount('comments', 2);
    }

    public function test_student_pagination_excludes_notes_and_masks_invalid_parent_links(): void
    {
        $issue = Issue::factory()->create();
        $url = "/api/v1/issues/{$issue->id}/comments";
        $this->signInAs($issue->reporter);
        $comments = Comment::factory()->state(['issue_id' => $issue->id, 'user_id' => User::factory()->staff()->create()->id]);
        $private = $comments->create(['is_internal' => true, 'body' => 'Internal only']);
        $first = $comments->create(['parent_id' => $private->id]);
        $comments->count(19)->create();
        $last = $comments->create();

        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 21)
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('data.0.parent_id', null)->assertDontSee('Internal only');
        $this->getJson("$url?page=2")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $last->id);
    }

    public function test_invalid_content_and_forged_author_or_issue_ids_are_rejected(): void
    {
        $issue = Issue::factory()->create();
        $this->signInAs($issue->reporter);
        $url = "/api/v1/issues/{$issue->id}/comments";

        $this->getJson("$url?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->postJson($url, ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson($url, ['body' => str_repeat('a', 3001), 'is_internal' => 'maybe', 'parent_id' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['body', 'is_internal', 'parent_id']);
        $this->postJson($url, ['body' => 'Hi', 'user_id' => 99, 'issue_id' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'issue_id']);
        $this->assertDatabaseEmpty('comments');
    }
}
