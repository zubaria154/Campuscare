<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class IssueHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_ordered_and_keeps_staff_notes_and_actor_ids_private(): void
    {
        $this->seed();
        $issue = Issue::where('status', 'closed')->sole();
        $url = "/api/v1/issues/{$issue->id}/history";
        $issue->history()->where('new_status', 'acknowledged')->update(['note' => 'Private diagnosis']);

        $this->getJson($url)->assertUnauthorized();
        foreach ([$issue->assignee, User::where('role', 'admin')->sole()] as $viewer) {
            Sanctum::actingAs($viewer);
            $history = $this->getJson($url)->assertOk()->assertJsonCount(6, 'data')
                ->assertJsonPath('data.0.changed_by', $issue->reporter_id)
                ->assertJsonPath('data.1.note', 'Private diagnosis')
                ->json('data');
            $this->assertSame(
                ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed'],
                array_column($history, 'new_status')
            );
        }

        Sanctum::actingAs($issue->reporter);
        $rows = $this->getJson($url)->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.5.new_status', 'closed')->assertDontSee('Private diagnosis')->json('data');
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('changed_by', $row);
            $this->assertArrayNotHasKey('note', $row);
        }
    }

    public function test_history_rechecks_visibility_and_soft_deletion(): void
    {
        $this->seed();
        $issue = Issue::where('status', 'in_progress')->sole();
        $url = "/api/v1/issues/{$issue->id}/history";
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();

        $previous = $issue->assignee;
        $replacement = User::factory()->staff()->create(['department_id' => $issue->department_id]);
        $issue->assignee()->associate($replacement);
        $issue->save();
        Sanctum::actingAs($previous);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($replacement);
        $this->getJson($url)->assertOk();
        $issue->delete();
        $this->getJson($url)->assertNotFound();
    }
}
