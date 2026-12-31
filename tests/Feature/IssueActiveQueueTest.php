<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class IssueActiveQueueTest extends TestCase
{
    use RefreshDatabase;

    private const ACTIVE = '/api/v1/issues?status_group=active';

    public function test_active_list_matches_dashboard_and_preserves_open_alias(): void
    {
        $this->freezeTime();
        $this->seed();
        Sanctum::actingAs(User::where('role', 'admin')->sole());
        $dashboard = $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('open', 4);
        $list = $this->getJson(self::ACTIVE)->assertOk()
            ->assertJsonPath('meta.total', $dashboard->json('open'));
        $this->assertSame(array_column($dashboard->json('queue'), 'id'), array_column($list->json('data'), 'id'));
        $this->assertEqualsCanonicalizing(
            ['submitted', 'acknowledged', 'assigned', 'in_progress'],
            array_column($list->json('data'), 'status')
        );
        $this->getJson('/api/v1/issues?status=open')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'submitted');
        $this->getJson(self::ACTIVE.'&unassigned=1')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_dashboard_filters_order_and_pagination_match_the_full_queue(): void
    {
        $this->freezeTime();
        Sanctum::actingAs(User::factory()->admin()->create());
        $team = Department::factory()->create();
        $base = Issue::factory()->state([
            'department_id' => $team->id, 'location_building' => 'Library', 'priority' => 'high',
            'created_at' => today('UTC')->subDays(6),
        ]);
        $high = $base->count(9)->create();
        $low = $base->create(['priority' => 'low']);
        $base->create(['department_id' => null]);
        $base->create(['location_building' => 'Hall']);
        $base->create(['created_at' => today('UTC')->subDays(6)->subSecond()]);
        $base->create(['created_at' => today('UTC')->addDay()]);
        $base->create()->delete();

        $filters = "days=7&building=Library&department_id={$team->id}";
        $dashboard = $this->getJson('/api/v1/dashboard?'.$filters)->assertOk()
            ->assertJsonPath('open', 10)->assertJsonCount(8, 'queue');
        $page = $this->getJson(self::ACTIVE.'&per_page=8&'.$filters)->assertOk()
            ->assertJsonPath('meta.total', $dashboard->json('open'));
        $this->assertSame(array_column($dashboard->json('queue'), 'id'), array_column($page->json('data'), 'id'));
        $this->assertSame($high->take(8)->modelKeys(), array_column($page->json('data'), 'id'));
        $this->getJson(self::ACTIVE.'&sort=priority&'.$filters)->assertOk()
            ->assertJsonPath('data.0.id', $high->last()->id);
        $this->assertStringContainsString('status_group=active', $page->json('links.next'));
        $this->getJson($page->json('links.next'))->assertOk()->assertJsonPath('meta.total', 10)
            ->assertJsonPath('data.0.id', $high->last()->id)->assertJsonPath('data.1.id', $low->id);
    }

    public function test_active_queue_preserves_student_and_staff_visibility(): void
    {
        $student = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $assigned = Issue::factory()->state([
            'reporter_id' => $student->id, 'assigned_to' => $staff->id, 'status' => 'assigned',
        ]);
        $visible = $assigned->create();
        $assigned->resolved()->create();
        $assigned->create()->delete();
        Issue::factory()->create(['status' => 'assigned', 'assigned_to' => User::factory()->staff()]);

        foreach ([$student, $staff] as $viewer) {
            Sanctum::actingAs($viewer);
            $this->getJson(self::ACTIVE)->assertOk()->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $visible->id);
        }
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('open', 1);
    }

    public function test_invalid_or_conflicting_active_filters_return_validation_errors(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        foreach (['status_group=unknown', 'status_group[]=active', 'status_group=active&status=open',
            'status_group=active&status=closed'] as $query) {
            $this->getJson('/api/v1/issues?'.$query)->assertUnprocessable()->assertJsonValidationErrors('status_group');
        }
        $this->getJson(self::ACTIVE.'&days=5&department_id=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['days', 'department_id']);
    }
}
