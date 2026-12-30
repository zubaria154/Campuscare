<?php

namespace Tests;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_follow_inbox_visibility_and_read_scope(): void
    {
        $this->seed();
        $item = Issue::where('status', 'in_progress')->firstOrFail();
        $student = $item->reporter;
        $staff = $item->assignee;
        $base = '/api/v1/issues/'.$item->id;
        $inbox = '/api/v1/notifications';
        $this->getJson($inbox)->assertUnauthorized();
        $this->postJson('/api/v1/live-ticket')->assertUnauthorized();
        Sanctum::actingAs($staff);
        $this->postJson($base.'/comments', ['body' => 'Team note', 'is_internal' => true])->assertCreated();
        Sanctum::actingAs($student);
        $this->getJson($inbox)->assertJsonPath('unread', 0);
        $this->getJson($base)->assertJsonPath('data.following', true);
        Sanctum::actingAs($staff);
        $this->postJson($base.'/comments', ['body' => 'On site'])->assertCreated();
        Sanctum::actingAs($student);
        $id = $this->getJson($inbox)->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('items.data.0.event', 'comment')->assertJsonPath('items.data.0.issue_id', $item->id)
            ->assertDontSee('Team note')->json('items.data.0.id');
        Sanctum::actingAs(User::factory()->create()->forceFill(['role' => 'student', 'status' => 'active']));
        $this->patchJson("$inbox/$id")->assertNotFound();
        $this->putJson($base.'/follow', ['following' => true])->assertForbidden();
        Sanctum::actingAs($student);
        $this->patchJson("$inbox/$id")->assertNoContent();
        $this->getJson($inbox)->assertJsonPath('unread', 0);
        $this->putJson($base.'/follow', ['following' => false])->assertOk();
        Sanctum::actingAs($staff);
        $this->postJson($base.'/comments', ['body' => 'New message'])->assertCreated();
        $this->patchJson($base.'/status', ['status' => 'resolved'])->assertOk();
        Sanctum::actingAs($student);
        $this->getJson($inbox)->assertJsonPath('unread', 1)->assertJsonPath('items.total', 2);
        $this->patchJson($inbox.'/all')->assertNoContent();
        $this->getJson($inbox)->assertJsonPath('unread', 0);
    }
}
