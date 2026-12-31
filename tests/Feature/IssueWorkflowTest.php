<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use RuntimeException;

class IssueWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    public function test_the_reporter_can_track_a_repair_without_seeing_private_notes(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create(['slas_hours' => 36]);
        $staff = User::factory()->staff()->create(['department_id' => $department->id]);

        $this->signInAs($student);
        $id = $this->postJson('/api/v1/issues', [
            'title' => 'Faulty socket', 'description' => 'Desk socket has no power.',
            'category_id' => Category::factory()->create()->id,
            'location_building' => 'Library', 'location_floor' => '2', 'location_room' => '201',
        ])->assertCreated()->assertJsonPath('status', 'submitted')->json('id');
        $url = "/api/v1/issues/$id";
        $this->patchJson($url, ['title' => 'Faulty desk socket'])->assertOk();
        $this->getJson('/api/v1/issues?status=open')->assertJsonPath('data.0.id', $id);
        $this->assertDatabaseHas('bookmarks', ['issue_id' => $id, 'user_id' => $student->id]);

        $this->signInAs($admin);
        $this->patchJson("$url/status", ['status' => 'acknowledged', 'note' => 'Private diagnosis'])
            ->assertOk()->assertJsonPath('history.1.note', 'Private diagnosis');
        $this->patchJson("$url/status", [
            'status' => 'assigned', 'department_id' => $department->id, 'assigned_to' => $staff->id,
        ])->assertOk()->assertJsonPath('target_hours', 36)->assertJsonPath('assigned_to', $staff->id);
        $this->assertDatabaseHas('bookmarks', ['issue_id' => $id, 'user_id' => $staff->id]);
        $department->slas_hours = 72;
        $department->save();

        $this->signInAs($staff);
        $this->patchJson("$url/status", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("$url/status", ['status' => 'resolved'])->assertOk()
            ->assertJsonPath('target_hours', 36)->assertJsonPath('status', 'resolved');
        $this->assertNotNull(Issue::findOrFail($id)->resolved_at);
        $this->patchJson("$url/status", ['status' => 'closed'])->assertForbidden();

        $this->signInAs($admin);
        $this->patchJson("$url/status", ['status' => 'closed'])->assertOk();
        $this->patchJson("$url/status", ['status' => 'closed'])->assertConflict();
        $history = $this->getJson("$url/history")->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.1.note', 'Private diagnosis')->json('data');
        $steps = ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed'];
        $this->assertSame($steps, array_column($history, 'new_status'));
        $this->assertSame([null, ...array_slice($steps, 0, -1)], array_column($history, 'old_status'));
        $this->assertSame([$student->id, $admin->id, $admin->id, $staff->id, $staff->id, $admin->id],
            array_column($history, 'changed_by'));
        $this->assertSame([
            'issue.updated', 'issue.acknowledged', 'issue.assigned', 'issue.in_progress', 'issue.resolved', 'issue.closed',
        ], AuditLog::orderBy('id')->pluck('action')->all());
        $this->assertSame($staff->id, AuditLog::where('action', 'issue.assigned')->sole()->details['assigned_to']);

        $this->signInAs($student);
        $this->getJson("$url/history")->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonMissingPath('data.1.changed_by')->assertJsonMissingPath('data.1.note')
            ->assertDontSee('Private diagnosis');
        $this->getJson($url)->assertOk()->assertJsonPath('history.5.new_status', 'closed')
            ->assertJsonMissingPath('history.1.changed_by')->assertJsonMissingPath('history.1.note')
            ->assertDontSee('Private diagnosis');
        $this->deleteJson($url)->assertForbidden();

        $this->signInAs($admin);
        $this->deleteJson($url)->assertNoContent();
        $this->getJson("$url/history")->assertNotFound();
        $this->getJson("$url/comments")->assertNotFound();
        $this->patchJson("$url/status", ['status' => 'closed'])->assertNotFound();
        $this->assertDatabaseCount('issue_history', 6);
    }

    public function test_access_rules_apply_to_history_and_transitions(): void
    {
        $department = Department::factory()->create();
        $staff = User::factory()->staff()->create(['department_id' => $department->id]);
        $issue = Issue::factory()->create([
            'status' => 'assigned', 'department_id' => $department->id, 'assigned_to' => $staff->id,
        ]);
        $url = "/api/v1/issues/{$issue->id}";
        $start = ['status' => 'in_progress'];

        $this->getJson("$url/history")->assertUnauthorized();
        $this->patchJson("$url/status", $start)->assertUnauthorized();
        $this->signInAs($issue->reporter);
        $this->patchJson("$url/status", $start)->assertForbidden();
        foreach ([User::factory()->create(), User::factory()->staff()->create(['department_id' => $department->id])] as $other) {
            $this->signInAs($other);
            $this->getJson("$url/history")->assertForbidden();
            $this->patchJson("$url/status", $start)->assertForbidden();
        }

        $staff->department_id = null;
        $staff->save();
        $this->signInAs($staff);
        $this->patchJson("$url/status", $start)->assertForbidden();
        $this->assertSame('assigned', $issue->refresh()->status);
        $this->assertDatabaseEmpty('issue_history');
    }

    public function test_reset_sessions_lose_access_to_every_new_route(): void
    {
        $issue = Issue::factory()->create();
        $url = "/api/v1/issues/{$issue->id}";
        $admin = User::factory()->admin()->create();
        $this->signInAs($admin);
        $admin->increment('session_version');

        $this->getJson("$url/history")->assertForbidden();
        $this->patchJson("$url/status", ['status' => 'acknowledged'])->assertForbidden();
        $this->getJson("$url/comments")->assertForbidden();
        $this->postJson("$url/comments", ['body' => 'Update'])->assertForbidden();
        $this->assertDatabaseEmpty('issue_history');
        $this->assertDatabaseEmpty('comments');
    }

    public function test_no_skipped_or_repeated_steps_and_no_updates_through_general_edit(): void
    {
        $issue = Issue::factory()->create();
        $this->signInAs(User::factory()->admin()->create());
        $url = "/api/v1/issues/{$issue->id}";
        $ack = ['status' => 'acknowledged'];

        $this->patchJson($url, $ack)->assertUnprocessable();
        $this->patchJson("$url/status", ['status' => 'open'])->assertUnprocessable();
        $this->patchJson("$url/status", ['status' => 'resolved'])->assertConflict();
        $this->patchJson("$url/status", $ack + [
            'assigned_to' => 2, 'department_id' => 1, 'note' => str_repeat('a', 1001),
            'target_hours' => 1, 'changed_by' => 1, 'resolved_at' => now()->toISOString(),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'assigned_to', 'department_id', 'note', 'target_hours', 'changed_by', 'resolved_at',
        ]);
        $this->patchJson("$url/status", $ack)->assertOk();
        $this->patchJson("$url/status", $ack)->assertConflict();
        $this->patchJson("$url/status", ['status' => 'submitted'])->assertConflict();
        $this->assertSame('acknowledged', $issue->refresh()->status);
        $this->assertDatabaseCount('issue_history', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_assignment_requires_an_active_staff_member_of_the_selected_department(): void
    {
        $this->signInAs(User::factory()->admin()->create());
        $issue = Issue::factory()->create(['status' => 'acknowledged']);
        $url = "/api/v1/issues/{$issue->id}/status";
        $department = Department::factory()->create();
        $assignment = ['status' => 'assigned', 'department_id' => $department->id];
        $this->patchJson($url, ['status' => 'assigned'])->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_to', 'department_id']);
        $this->patchJson($url, ['status' => 'assigned', 'department_id' => 9999, 'assigned_to' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        foreach ([
            $issue->reporter,
            User::factory()->staff()->create(['department_id' => Department::factory()->create()->id]),
            User::factory()->staff()->create(['department_id' => $department->id, 'status' => 'disabled']),
        ] as $candidate) {
            $this->patchJson($url, $assignment + ['assigned_to' => $candidate->id])
                ->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
        }
        $this->assertNull($issue->refresh()->assigned_to);
        $this->assertDatabaseEmpty('issue_history');
        $this->assertDatabaseEmpty('bookmarks');
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_failed_audit_write_rolls_back_assignment_history_and_following(): void
    {
        $this->signInAs(User::factory()->admin()->create());
        $issue = Issue::factory()->create(['status' => 'acknowledged']);
        $department = Department::factory()->create();
        $staff = User::factory()->staff()->create(['department_id' => $department->id]);
        AuditLog::creating(function () {
            throw new RuntimeException('Simulated audit failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->patchJson("/api/v1/issues/{$issue->id}/status", [
                'status' => 'assigned', 'department_id' => $department->id, 'assigned_to' => $staff->id,
            ]);
            $this->fail('The audit failure should abort the assignment.');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated audit failure', $error->getMessage());
        }

        $this->assertSame('acknowledged', $issue->refresh()->status);
        $this->assertNull($issue->assigned_to);
        $this->assertNull($issue->target_hours);
        $this->assertDatabaseEmpty('bookmarks');
        $this->assertDatabaseEmpty('issue_history');
        $this->assertDatabaseEmpty('audit_logs');
    }
}
