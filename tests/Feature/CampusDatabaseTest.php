<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\Department;
use App\Models\Feedback;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class CampusDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_can_be_seeded_twice_and_navigated_from_both_sides(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 3);
        $issue = Issue::sole();
        $this->assertSame(IssueStatus::Resolved, $issue->status);
        $this->assertSame(UserRole::Student, $issue->reporter->role);
        $this->assertSame(UserRole::Staff, $issue->assignee->role);
        $this->assertTrue($issue->department->lead->is($issue->assignee));
        $this->assertTrue($issue->assignee->department->is($issue->department));
        $this->assertTrue($issue->reporter->reportedIssues->sole()->is($issue));
        $this->assertTrue($issue->assignee->assignedIssues->sole()->is($issue));
        $this->assertTrue($issue->location->issues->sole()->is($issue));
        $this->assertTrue($issue->category->issues->sole()->is($issue));
        $this->assertTrue($issue->comments->sole()->author->is($issue->assignee));
        $this->assertTrue($issue->attachments->sole()->uploader->is($issue->reporter));
        $this->assertTrue($issue->followers->sole()->is($issue->reporter));
        $this->assertNotNull($issue->reporter->followedIssues->sole()->pivot->created_at);
        $this->assertSame(5, $issue->feedback->rating);
        $this->assertSame([
            IssueStatus::Submitted,
            IssueStatus::Acknowledged,
            IssueStatus::Assigned,
            IssueStatus::InProgress,
            IssueStatus::Resolved,
        ], $issue->history->pluck('to_status')->all());
        $this->assertTrue($issue->history[2]->toAssignee->is($issue->assignee));

        $notification = $issue->reporter->unreadNotifications->sole();
        $this->assertTrue($notification->notifiable->is($issue->reporter));
        $this->assertSame($issue->id, $notification->data['issue_id']);
        $log = $issue->auditLogs->sole();
        $this->assertTrue($log->auditable->is($issue));
        $this->assertSame(UserRole::Admin, $log->actor->role);
        $this->assertSame($issue->assignee->id, $log->new_values['assigned_to']);
    }

    public function test_demo_does_not_replace_an_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'admin@campuscare.test']);
        $this->seed();

        $this->assertSame(UserRole::Student, $existing->refresh()->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseEmpty('issues');
    }

    public function test_user_input_cannot_grant_privileges_and_password_is_hidden(): void
    {
        $password = Str::password();
        $user = User::create([
            'name' => 'Test student', 'email' => 'new@campuscare.test', 'password' => $password,
            'role' => 'admin', 'status' => 'active',
        ])->refresh();

        $this->assertSame(UserRole::Student, $user->role);
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_permanent_deletion_cascades_to_issue_details_but_keeps_audit_log(): void
    {
        $this->seed();
        $issue = Issue::sole();
        $issue->delete();
        $this->assertSoftDeleted($issue);
        $this->assertDatabaseCount('issue_history', 5);
        $this->assertTrue(AuditLog::sole()->auditable->is($issue));

        $issue->forceDelete();
        foreach (['attachments', 'comments', 'issue_history', 'issue_follows', 'feedback'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertNull(AuditLog::sole()->auditable);
    }

    public function test_removing_a_lead_preserves_the_department_issue_and_audit_record(): void
    {
        $lead = User::factory()->staff()->create();
        $department = Department::factory()->create(['lead_id' => $lead]);
        $issue = Issue::factory()->create(['department_id' => $department, 'assigned_to' => $lead]);
        $log = AuditLog::factory()->create(['actor_id' => $lead, 'auditable_id' => $issue]);
        $lead->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'assigned', 'data' => []]);

        $lead->delete();
        $this->assertDatabaseCount('notifications', 1);
        $lead->forceDelete();
        $this->assertDatabaseEmpty('notifications');
        $this->assertNull($department->refresh()->lead_id);
        $this->assertNull($issue->refresh()->assigned_to);
        $this->assertNull($log->refresh()->actor_id);
        $this->assertTrue($log->auditable->is($issue));
    }

    public function test_reporter_cannot_be_permanently_deleted_while_a_report_exists(): void
    {
        $issue = Issue::factory()->create();
        $this->expectException(QueryException::class);
        $issue->reporter->forceDelete();
    }

    public function test_comment_replies_survive_soft_delete_and_cascade_on_permanent_delete(): void
    {
        $parent = Comment::factory()->create();
        $reply = Comment::factory()->create([
            'issue_id' => $parent->issue_id, 'user_id' => $parent->user_id, 'parent_id' => $parent,
        ]);
        $this->assertTrue($reply->parent->is($parent));
        $this->assertTrue($parent->replies->sole()->is($reply));

        $parent->delete();
        $this->assertModelExists($reply);
        $parent->forceDelete();
        $this->assertModelMissing($reply);
    }

    public function test_duplicate_follows_are_rejected(): void
    {
        $issue = Issue::factory()->create();
        $issue->followers()->attach($issue->reporter);
        $this->expectException(UniqueConstraintViolationException::class);
        $issue->followers()->attach($issue->reporter);
    }

    public function test_only_one_rating_is_allowed_per_issue(): void
    {
        $feedback = Feedback::factory()->create();
        $this->expectException(UniqueConstraintViolationException::class);
        Feedback::factory()->create(['issue_id' => $feedback->issue_id]);
    }

    public static function invalidRatings(): array
    {
        return [[0], [6]];
    }

    #[DataProvider('invalidRatings')]
    public function test_database_rejects_ratings_outside_one_to_five(int $rating): void
    {
        $issue = Issue::factory()->resolved()->create();
        $this->expectException(QueryException::class);
        DB::table('feedback')->insert(['issue_id' => $issue->id, 'rating' => $rating]);
    }
}
