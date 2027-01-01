<?php

namespace Tests\Feature;

use App\Events\IssueChanged;
use App\Models\Feedback;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IssueFeedbackTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    public function test_reporter_rates_once_and_only_authorised_detail_views_include_the_review(): void
    {
        $staff = User::factory()->staff()->create();
        $admin = User::factory()->admin()->create();
        $issue = Issue::factory()->resolved()->create(['assigned_to' => $staff->id]);
        $url = "/api/v1/issues/{$issue->id}";
        $review = ['rating' => 5, 'comment' => 'The network is stable now.'];

        $this->signInAs($issue->reporter);
        $this->getJson($url)->assertOk()->assertJsonStructure(['review'])->assertJsonPath('review', null);
        $this->postJson("$url/feedback", $review)->assertCreated()->assertExactJson(['data' => $review]);
        $this->postJson("$url/feedback", ['rating' => 1])->assertConflict();
        $this->assertDatabaseCount('feedback', 1);
        $this->assertDatabaseHas('feedback', ['issue_id' => $issue->id, 'user_id' => $issue->reporter_id] + $review);
        $this->assertSame('resolved', $issue->refresh()->status);
        $this->assertDatabaseEmpty('issue_history');

        foreach ([$issue->reporter, $staff, $admin] as $reader) {
            $this->signInAs($reader);
            $this->assertEquals($review, $this->getJson($url)->assertOk()->json('review'));
            $this->getJson('/api/v1/issues')->assertOk()->assertJsonPath('data.0.id', $issue->id)
                ->assertJsonMissingPath('data.0.review')->assertDontSee($review['comment']);
        }
        $this->signInAs(User::factory()->create());
        $this->getJson($url)->assertForbidden()->assertDontSee($review['comment']);

        // With PR #27, each participant receives one refresh signal, even after a retry.
        if (class_exists(IssueChanged::class)) {
            $rows = DB::table('notifications')->get();
            $this->assertEqualsCanonicalizing(
                [$issue->reporter_id, $staff->id, $admin->id], $rows->pluck('notifiable_id')->all()
            );
            foreach ($rows as $row) {
                $this->assertSame('issue.feedback', $row->type);
                $this->assertEquals(['issue_id' => $issue->id, 'status' => 'resolved'],
                    json_decode($row->data, true, 512, JSON_THROW_ON_ERROR));
            }
        }
    }

    public function test_rating_is_per_issue_and_closed_reports_allow_an_optional_comment(): void
    {
        $student = User::factory()->create();
        $this->signInAs($student);
        $reports = Issue::factory()->resolved()->state(['reporter_id' => $student->id]);
        $closed = $reports->create(['status' => 'closed']);
        $resolved = $reports->create();

        $this->postJson("/api/v1/issues/{$closed->id}/feedback", ['rating' => 1])
            ->assertCreated()->assertExactJson(['data' => ['rating' => 1, 'comment' => null]]);
        $this->postJson("/api/v1/issues/{$resolved->id}/feedback", ['rating' => 4, 'comment' => null])
            ->assertCreated()->assertExactJson(['data' => ['rating' => 4, 'comment' => null]]);

        $this->signInAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/dashboard?days=0')->assertOk()->assertJson(['rating_count' => 2, 'rating' => 2.5]);
        $this->deleteJson("/api/v1/issues/{$closed->id}")->assertNoContent();
        $this->getJson('/api/v1/dashboard?days=0')->assertOk()->assertJson(['rating_count' => 1, 'rating' => 4]);
        $this->signInAs($student);
        $this->postJson("/api/v1/issues/{$closed->id}/feedback", ['rating' => 2])->assertNotFound();
        $this->assertDatabaseCount('feedback', 2);
    }

    public function test_only_the_active_student_reporter_can_submit_feedback(): void
    {
        $staff = User::factory()->staff()->create();
        $issue = Issue::factory()->resolved()->create(['assigned_to' => $staff->id]);
        $url = "/api/v1/issues/{$issue->id}/feedback";
        $this->postJson($url, ['rating' => 3])->assertUnauthorized();

        foreach ([User::factory()->create(), $staff, User::factory()->admin()->create()] as $other) {
            $this->signInAs($other);
            $this->postJson($url, ['rating' => 3])->assertForbidden();
        }
        foreach (['pending', 'disabled'] as $status) {
            $issue->reporter->forceFill(['status' => $status])->save();
            $this->signInAs($issue->reporter);
            $this->postJson($url, ['rating' => 3])->assertForbidden();
        }
        $this->assertDatabaseEmpty('feedback');
        $this->assertDatabaseEmpty('notifications');
    }

    public function test_every_unfinished_stage_rejects_feedback(): void
    {
        $reporter = User::factory()->create();
        $this->signInAs($reporter);
        foreach (['submitted', 'acknowledged', 'assigned', 'in_progress'] as $status) {
            $issue = Issue::factory()->create(['reporter_id' => $reporter->id, 'status' => $status]);
            $this->postJson("/api/v1/issues/{$issue->id}/feedback", ['rating' => 4])->assertConflict();
        }
        $this->assertDatabaseEmpty('feedback');
        $this->assertDatabaseEmpty('notifications');
    }

    public function test_invalid_ratings_oversized_comments_and_forged_ids_cannot_create_reviews(): void
    {
        $issue = Issue::factory()->resolved()->create();
        $this->signInAs($issue->reporter);
        $url = "/api/v1/issues/{$issue->id}/feedback";
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('rating');
        foreach ([0, 6, -1, 2.5, true, '5', null, [4]] as $rating) {
            $this->postJson($url, compact('rating'))->assertUnprocessable()->assertJsonValidationErrors('rating');
        }
        foreach ([str_repeat('a', 1001), ['text']] as $comment) {
            $this->postJson($url, ['rating' => 3, 'comment' => $comment])
                ->assertUnprocessable()->assertJsonValidationErrors('comment');
        }
        $this->postJson($url, ['rating' => 3, 'user_id' => 99, 'issue_id' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'issue_id']);
        $this->assertDatabaseEmpty('feedback');
        $this->assertDatabaseEmpty('notifications');

        $review = ['rating' => 3, 'comment' => str_repeat('a', 1000)];
        $this->postJson($url, $review)->assertCreated()->assertExactJson(['data' => $review]);
    }

    public function test_failure_after_insert_rolls_back_the_review(): void
    {
        $issue = Issue::factory()->resolved()->create();
        $this->signInAs($issue->reporter);
        Feedback::created(function () {
            throw new RuntimeException('Simulated feedback failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson("/api/v1/issues/{$issue->id}/feedback", ['rating' => 4]);
            $this->fail('The write should have failed.');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated feedback failure', $error->getMessage());
        }
        $this->assertDatabaseEmpty('feedback');
        $this->assertDatabaseEmpty('notifications');
    }
}
