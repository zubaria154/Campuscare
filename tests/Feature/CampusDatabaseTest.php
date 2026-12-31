<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\Department;
use App\Models\Feedback;
use App\Models\Issue;
use App\Models\IssueHistory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class CampusDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_exposes_the_database_fields_used_by_the_backend(): void
    {
        $this->assertTrue(Schema::hasColumns('issues', [
            'location_building', 'location_floor', 'location_room', 'target_hours', 'resolved_at', 'deleted_at',
        ]));
        $this->assertTrue(Schema::hasColumns('users', ['department_id', 'session_version']));
        $this->assertTrue(Schema::hasColumns('categories', ['icon', 'color_code', 'is_active', 'default_priority']));
        $this->assertFalse(Schema::hasTable('locations'));
        $this->assertFalse(Schema::hasTable('issue_follows'));
        $this->assertDatabaseCount('categories', 7);
        $this->assertDatabaseHas('categories', ['name' => 'Electrical', 'default_priority' => 'medium', 'is_active' => true]);
    }

    public function test_queue_indexes_cover_the_active_reporter_and_assignee_lists(): void
    {
        $this->assertTrue(Schema::hasIndex('issues', ['deleted_at', 'reporter_id', 'created_at', 'id']));
        $this->assertTrue(Schema::hasIndex('issues', ['deleted_at', 'assigned_to', 'created_at', 'id']));
        if (DB::getDriverName() === 'mysql') {
            $this->assertTrue(Schema::hasIndex('issues', ['title', 'description'], 'fulltext'));
        }
    }

    public function test_demo_is_repeatable_and_covers_the_six_stage_workflow(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('issues', 6);
        $this->assertDatabaseCount('issue_history', 21);
        $this->assertDatabaseCount('bookmarks', 1);
        $this->assertDatabaseCount('comments', 3);
        $this->assertDatabaseCount('feedback', 1);
        $states = ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed'];
        $this->assertSame($states, Issue::orderBy('id')->pluck('status')->all());
        $issue = Issue::where('status', 'closed')->sole();
        $history = $issue->history()->orderBy('id')->get();
        $this->assertSame($states, $history->pluck('new_status')->all());
        $this->assertSame([null, 'submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved'], $history->pluck('old_status')->all());
        $this->assertSame('admin', $history[2]->actor->role);
        $this->assertSame('student', $issue->reporter->role);
        $this->assertSame('staff', $issue->assignee->role);
        $this->assertTrue($issue->assignee->department->is($issue->department));
        $this->assertCount(6, $issue->reporter->reports);
        $this->assertCount(4, $issue->assignee->assignments);
        $this->assertCount(6, $issue->category->issues);
        $this->assertSame(5, $issue->feedback->sole()->rating);
        $this->assertTrue($issue->feedback->sole()->user->is($issue->reporter));
        $active = Issue::where('status', 'in_progress')->sole();
        $this->assertTrue($active->followers->sole()->is($active->reporter));
        $this->assertNotNull($active->reporter->followedIssues->sole()->pivot->created_at);
        $this->assertSame(1, $active->comments()->where('is_internal', true)->count());
        $this->assertTrue($active->comments()->whereNotNull('parent_id')->sole()->author->is($active->assignee));
    }

    public function test_demo_does_not_replace_an_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'admin@example.invalid']);
        $this->seed();

        $this->assertSame('student', $existing->refresh()->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseEmpty('issues');
        $this->assertDatabaseEmpty('departments');
    }

    public function test_user_input_cannot_grant_privileges_or_change_session_version(): void
    {
        $password = Str::password();
        $user = User::create([
            'name' => 'Test student', 'email' => 'new@campuscare.test', 'password' => $password,
            'role' => 'admin', 'status' => 'active', 'session_version' => 99,
        ])->refresh();

        $this->assertSame('student', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertSame(0, $user->session_version);
        $this->assertTrue(Hash::check($password, $user->password));
        $user->increment('session_version');
        $this->assertSame(1, $user->refresh()->session_version);
        foreach (['password', 'remember_token', 'session_version'] as $field) {
            $this->assertArrayNotHasKey($field, $user->toArray());
        }
    }

    public function test_changes_to_service_targets_leave_existing_snapshots_intact(): void
    {
        $this->seed();
        $department = Department::sole();
        $this->assertSame(48, $department->slas_hours);
        $this->assertSame(2, Issue::whereNull('target_hours')->count());
        $department->slas_hours = 72;
        $department->save();
        $setting = Setting::factory()->create(['key' => 'campus.default_sla', 'value' => '96']);
        $this->assertSame('96', $setting->refresh()->value);
        $this->assertSame(4, $department->issues()->where('target_hours', 48)->count());
        $department->delete();
        $this->assertSame(6, Issue::whereNull('department_id')->count());
        $this->assertSame(4, Issue::where('target_hours', 48)->count());
        $this->assertNull(User::where('role', 'staff')->sole()->department_id);
    }

    public function test_report_fields_allow_location_but_protect_assignment_and_workflow(): void
    {
        $issue = Issue::factory()->create();
        $reporter = $issue->reporter_id;
        $issue->fill([
            'location_building' => 'Block B', 'location_floor' => '4', 'location_room' => '405',
            'reporter_id' => null, 'assigned_to' => $reporter, 'target_hours' => 1, 'status' => 'closed',
        ])->save();
        $issue->refresh();
        $this->assertSame('405', $issue->location_room);
        $this->assertSame('submitted', $issue->status);
        $this->assertSame($reporter, $issue->reporter_id);
        $this->assertNull($issue->assigned_to);
        $this->assertNull($issue->target_hours);
    }

    public function test_only_permanent_issue_deletion_cascades_and_audit_is_retained(): void
    {
        $issue = Issue::factory()->resolved()->create();
        $issue->followers()->attach($issue->reporter);
        Comment::factory()->create(['issue_id' => $issue]);
        Attachment::factory()->create(['issue_id' => $issue]);
        IssueHistory::factory()->create(['issue_id' => $issue]);
        Feedback::factory()->create(['issue_id' => $issue]);
        $log = AuditLog::factory()->create(['action' => 'issue.deleted', 'details' => ['issue_id' => $issue->id]]);

        $issue->delete();
        $this->assertSoftDeleted($issue);
        $children = ['attachments', 'comments', 'issue_history', 'bookmarks', 'feedback'];
        foreach ($children as $table) {
            $this->assertDatabaseCount($table, 1);
        }

        $issue->forceDelete();
        foreach ($children as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertSame($issue->id, $log->refresh()->details['issue_id']);
        $this->assertSame('admin', $log->actor->role);
    }

    public function test_deleting_a_department_head_keeps_reports_and_cleans_up_polymorphic_data(): void
    {
        $head = User::factory()->staff()->create();
        $department = Department::factory()->create(['head_user_id' => $head]);
        $head->department()->associate($department)->save();
        $this->assertTrue($department->head->is($head));
        $this->assertTrue($department->members->sole()->is($head));
        $issue = Issue::factory()->create(['department_id' => $department, 'assigned_to' => $head]);
        $head->followedIssues()->attach($issue);
        $log = AuditLog::factory()->create(['user_id' => $head]);
        $head->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'report', 'data' => ['issue_id' => $issue->id, 'event' => 'assigned'],
        ]);
        $this->assertTrue($head->unreadNotifications->sole()->notifiable->is($head));
        $this->assertSame($issue->id, $head->unreadNotifications->sole()->data['issue_id']);
        $head->createToken('test');
        $this->assertTrue($head->tokens->sole()->tokenable->is($head));

        $head->delete();
        $this->assertDatabaseEmpty('bookmarks');
        $this->assertDatabaseEmpty('notifications');
        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->assertNull($department->refresh()->head_user_id);
        $this->assertNull($issue->refresh()->assigned_to);
        $this->assertNull($log->refresh()->user_id);
    }

    public function test_reporter_cannot_be_deleted_while_a_report_exists(): void
    {
        $issue = Issue::factory()->create();
        $issue->reporter->createToken('reporter');
        try {
            $issue->reporter->delete();
            $this->fail('Reporter deletion succeeded.');
        } catch (QueryException) {
            $this->assertModelExists($issue->reporter);
            $this->assertDatabaseCount('personal_access_tokens', 1);
        }
    }

    public function test_comment_replies_survive_parent_deletion(): void
    {
        $parent = Comment::factory()->create();
        $reply = Comment::factory()->create([
            'issue_id' => $parent->issue_id, 'user_id' => $parent->user_id, 'parent_id' => $parent,
        ]);
        $this->assertTrue($reply->parent->is($parent));
        $this->assertTrue($parent->replies->sole()->is($reply));
        $parent->delete();
        $this->assertNull($reply->refresh()->parent_id);
    }

    public function test_attachment_paths_are_private_and_unique(): void
    {
        $photo = Attachment::factory()->create();
        $this->assertTrue($photo->uploader->is($photo->issue->reporter));
        $this->assertArrayNotHasKey('filepath', $photo->toArray());
        $this->expectException(UniqueConstraintViolationException::class);
        Attachment::factory()->create(['issue_id' => $photo->issue_id, 'filepath' => $photo->filepath]);
    }

    public function test_duplicate_follows_are_rejected(): void
    {
        $issue = Issue::factory()->create();
        $issue->followers()->attach($issue->reporter);
        $this->expectException(UniqueConstraintViolationException::class);
        $issue->followers()->attach($issue->reporter);
    }

    public function test_feedback_is_unique_per_issue_and_user(): void
    {
        $feedback = Feedback::factory()->create();
        $this->assertTrue($feedback->issue->reporter->is($feedback->user));
        $this->expectException(UniqueConstraintViolationException::class);
        Feedback::factory()->create(['issue_id' => $feedback->issue_id, 'user_id' => $feedback->user_id]);
    }

    public static function invalidRatings(): array
    {
        return [[0], [6]];
    }

    #[DataProvider('invalidRatings')]
    public function test_database_rejects_invalid_ratings_on_insert(int $rating): void
    {
        $issue = Issue::factory()->resolved()->create();
        $this->expectException(QueryException::class);
        DB::table('feedback')->insert(['issue_id' => $issue->id, 'user_id' => $issue->reporter_id, 'rating' => $rating]);
    }

    public function test_database_rejects_invalid_ratings_on_update(): void
    {
        $review = Feedback::factory()->create(['rating' => 1]);
        $this->expectException(QueryException::class);
        DB::table('feedback')->where('id', $review->id)->update(['rating' => 6]);
    }
}
