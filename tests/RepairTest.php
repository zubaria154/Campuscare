<?php

namespace Tests;

use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class RepairTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?int $department = null): User
    {
        return User::forceCreate(['name' => $role, 'email' => uniqid().'@example.org', 'status' => 'active',
            'password' => bin2hex(random_bytes(16)), 'role' => $role, 'department_id' => $department]);
    }

    private function report(User $student): string
    {
        Sanctum::actingAs($student);
        $id = $this->postJson('/api/v1/issues', [
            'title' => 'Lights', 'description' => 'Flickering', 'priority' => 'medium', 'category_id' => 2,
            'location_building' => 'A', 'location_floor' => '2', 'location_room' => '206',
        ])->assertCreated()->json('data.id');
        return '/api/v1/issues/'.$id;
    }

    public function test_status_progression_and_privacy(): void
    {
        $team = Department::forceCreate(['name' => 'Repairs']);
        $staff = $this->user('staff', $team->id);
        $admin = $this->user('admin');
        $student = $this->user('student');
        $url = $this->report($student);
        $status = $url.'/status';
        $ack = ['status' => 'acknowledged', 'note' => 'Private diagnosis'];
        $assign = ['status' => 'assigned', 'department_id' => $team->id, 'assigned_to' => $staff->id];
        $this->patchJson($status, $ack)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->patchJson($status, $assign)->assertConflict();
        $this->patchJson($status, $ack)->assertOk();
        $this->patchJson($status, $ack)->assertConflict();
        $this->patchJson($status, ['department_id' => 999] + $assign)->assertUnprocessable();
        $this->patchJson($status, ['assigned_to' => $student->id] + $assign)->assertUnprocessable();
        $this->patchJson($status, $assign)->assertOk()->assertJsonPath('data.technician', 'staff');
        $this->assertDatabaseHas('issues', ['status' => 'assigned', 'target_hours' => 48]);
        Sanctum::actingAs($this->user('staff', $team->id));
        $this->patchJson($status, ['status' => 'in_progress'])->assertForbidden();
        Sanctum::actingAs($staff);
        $this->patchJson($status, ['status' => 'in_progress'])->assertOk();
        $this->patchJson($status, ['status' => 'resolved'])->assertOk();
        $this->assertNotNull(Issue::sole()->resolved_at);
        $this->patchJson($status, ['status' => 'closed'])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->patchJson($status, ['status' => 'closed'])->assertOk()->assertJsonPath('data.history.1.note', 'Private diagnosis');
        Sanctum::actingAs($student);
        $this->getJson($url)->assertJsonCount(6, 'data.history')->assertJsonPath('data.status', 'closed')
            ->assertJsonMissingPath('data.history.1.note')->assertDontSee('Private diagnosis');
        $this->assertDatabaseCount('audit_logs', 5);
    }

    public function test_comment_visibility_and_moderation(): void
    {
        $student = $this->user('student');
        $admin = $this->user('admin');
        $url = $this->report($student).'/comments';
        $public = $this->postJson($url, ['body' => 'Please check'])->assertCreated()->json('id');
        $this->postJson($url, ['body' => '   '])->assertUnprocessable();
        $this->postJson($url, ['body' => 'Hidden', 'is_internal' => true])->assertForbidden();
        $this->deleteJson("$url/$public")->assertForbidden();
        Sanctum::actingAs($this->user('student'));
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, ['body' => 'Other'])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson($url, ['body' => 'Team only', 'is_internal' => true])->assertCreated();
        $this->getJson($url)->assertJsonPath('total', 2);
        Sanctum::actingAs($student);
        $this->getJson($url)->assertJsonPath('total', 1)->assertJsonPath('data.0.body', 'Please check')
            ->assertDontSee('Team only')->assertJsonMissingPath('data.0.author.email');
        Sanctum::actingAs($admin);
        $this->deleteJson("$url/$public")->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'comment.removed']);
    }

    public function test_replies_stay_on_one_report_and_preserve_the_audience(): void
    {
        $student = $this->user('student');
        $a = $this->report($student).'/comments';
        $b = $this->report($student).'/comments';
        $root = $this->postJson($a, ['body' => 'Can you visit?'])->assertCreated()->json('id');
        $admin = $this->user('admin');
        Sanctum::actingAs($admin);
        $reply = ['body' => 'Tomorrow', 'parent_id' => $root];
        $this->postJson($b, $reply)->assertNotFound();
        $this->postJson($a, $reply)->assertCreated();
        $secret = $this->postJson($a, ['body' => 'Tools', 'is_internal' => true])->assertCreated()->json('id');
        $this->postJson($a, ['body' => 'Team answer','parent_id' => $secret,'is_internal' => true])->assertCreated();
        $this->postJson($a, ['body' => 'Public','parent_id' => $secret])->assertNotFound();
        Sanctum::actingAs($student);
        $this->postJson($a, ['body' => 'Question','parent_id' => $secret])->assertNotFound();
        $this->getJson($a)->assertJsonPath('total', 2)->assertJsonPath('data.0.parent.body', 'Can you visit?')
            ->assertDontSee('Tools')->assertDontSee('Team answer');
        Sanctum::actingAs($admin);
        $this->deleteJson("$a/$root")->assertNoContent();
        Sanctum::actingAs($student);
        $this->getJson($a)->assertJsonPath('data.0.parent_id', null)->assertJsonPath('data.0.body', 'Tomorrow');
    }

    public function test_directory_changes_and_references(): void
    {
        $admin = $this->user('admin');
        $this->report($this->user('student'));
        $root = '/api/v1/';
        $category = ['name' => 'Doors', 'default_priority' => 'high', 'is_active' => true];
        $this->getJson($root.'directory')->assertForbidden();
        $this->postJson($root.'categories', $category)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->deleteJson($root.'categories/2')->assertConflict();
        $id = $this->postJson($root.'categories', $category)->assertCreated()->json('id');
        $this->getJson($root.'categories')->assertJsonFragment(['name' => 'Doors', 'default_priority' => 'high']);
        $this->putJson($root."categories/$id", ['is_active' => false] + $category)->assertOk();
        $this->getJson($root.'categories')->assertDontSee('Doors');
        $this->deleteJson($root."categories/$id")->assertNoContent();
        $this->postJson($root.'departments', ['name' => 'Lab', 'slas_hours' => 0])->assertUnprocessable();
        $id = $this->postJson($root.'departments', ['name' => 'Lab', 'slas_hours' => 48])->assertCreated()->json('id');
        $this->putJson($root."departments/$id", ['name' => 'Lab', 'slas_hours' => 24])->assertOk();
        $this->user('staff', $id);
        $this->deleteJson($root."departments/$id")->assertConflict();
    }
}
