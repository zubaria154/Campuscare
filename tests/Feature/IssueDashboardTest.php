<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Feedback;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class IssueDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const DASHBOARD = '/api/v1/dashboard';

    public function test_dashboard_requires_active_staff_or_admin_and_valid_filters(): void
    {
        $this->getJson(self::DASHBOARD)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::DASHBOARD)->assertForbidden();
        Sanctum::actingAs(User::factory()->staff()->create(['status' => 'disabled']));
        $this->getJson(self::DASHBOARD)->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson(self::DASHBOARD.'?days=5&building[]=A&department_id=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['days', 'building', 'department_id']);
    }

    public function test_staff_metrics_queue_and_ratings_cover_only_their_own_assignments(): void
    {
        $this->freezeTime();
        $staff = User::factory()->staff()->create();
        Sanctum::actingAs($staff);
        $own = Issue::factory()->state(['assigned_to' => $staff->id, 'status' => 'assigned']);
        $pending = $own->create();
        $done = $own->resolved()->create(['created_at' => now()->subHours(2), 'target_hours' => 3]);
        Feedback::factory()->create(['issue_id' => $done->id, 'rating' => 4]);
        $other = Issue::factory()->state(['assigned_to' => User::factory()->staff()->create()->id]);
        $other->create(['status' => 'assigned', 'priority' => 'high']);
        $outside = $other->resolved()->create(['created_at' => now()->subHours(5), 'target_hours' => 3]);
        Feedback::factory()->create(['issue_id' => $outside->id, 'rating' => 1]);
        Issue::factory()->create();

        $this->getJson(self::DASHBOARD.'?days=0')->assertOk()->assertJson([
            'total' => 2, 'open' => 1, 'resolved' => 1, 'measured' => 1, 'mean_hours' => 2,
            'met' => 1, 'eligible' => 1, 'sla' => 100, 'rating_count' => 1, 'rating' => 4,
            'statuses' => ['submitted' => 0, 'acknowledged' => 0, 'assigned' => 1,
                'in_progress' => 0, 'resolved' => 1, 'closed' => 0],
        ])->assertJsonMissingPath('categories')->assertJsonMissingPath('buildings')
            ->assertJsonCount(1, 'queue')->assertJsonPath('queue.0.id', $pending->id);
    }

    public function test_all_admin_views_apply_the_same_building_department_and_utc_window(): void
    {
        $this->freezeTime();
        Sanctum::actingAs(User::factory()->admin()->create());
        $department = Department::factory()->create();
        $category = Category::factory()->create();
        $reports = Issue::factory()->state([
            'location_building' => 'Block A', 'department_id' => $department->id,
            'category_id' => $category->id, 'created_at' => today('UTC')->subDays(6),
        ]);
        $selected = $reports->create();
        $reports->create(['location_building' => 'Block AB']);
        $reports->create(['department_id' => Department::factory()->create()->id]);
        $reports->create(['created_at' => today('UTC')->subDays(6)->subSecond()]);
        $deleted = $reports->resolved()->create();
        Feedback::factory()->create(['issue_id' => $deleted->id]);
        $deleted->delete();

        $filters = '?days=7&building=Block%20A&department_id='.$department->id;
        $this->getJson(self::DASHBOARD.$filters)->assertOk()->assertJson([
            'total' => 1, 'rating_count' => 0, 'rating' => null, 'sla' => null, 'mean_hours' => null,
            'categories' => [['id' => $category->id, 'label' => $category->name, 'qty' => 1]],
            'buildings' => [['label' => 'Block A', 'qty' => 1]],
        ])->assertJsonCount(1, 'buildings')->assertJsonCount(1, 'categories')
            ->assertJsonCount(1, 'queue')->assertJsonPath('queue.0.id', $selected->id);
        $this->getJson('/api/v1/analytics/summary'.$filters)->assertOk()->assertJsonPath('total_issues', 1);
        $this->getJson('/api/v1/analytics/by-category'.$filters)->assertOk()
            ->assertExactJson([['category' => $category->name, 'count' => 1]]);
    }

    public function test_queue_prioritises_urgent_work_then_oldest_reports_and_limits_the_preview(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $reports = Issue::factory()->state(['reporter_id' => User::factory()->create()->id]);
        $reports->count(7)->create(['priority' => 'low', 'created_at' => now()->subDay()]);
        $reports->resolved()->create(['priority' => 'high']);
        $recent = $reports->create(['priority' => 'high']);
        $older = $reports->create(['priority' => 'high', 'created_at' => now()->subHour()]);

        $this->getJson(self::DASHBOARD)->assertOk()->assertJsonCount(8, 'queue')
            ->assertJsonStructure(['queue' => [['id', 'title', 'status', 'priority', 'location_building', 'location_room']]])
            ->assertJsonPath('queue.0.id', $older->id)->assertJsonPath('queue.1.id', $recent->id)
            ->assertJsonPath('queue.2.priority', 'low');
    }
}
