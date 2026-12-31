<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class IssueSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_and_bookmarks_cannot_widen_reporter_or_assignee_access(): void
    {
        $staff = User::factory()->staff()->create();
        $visible = Issue::factory()->create(['assigned_to' => $staff->id, 'status' => 'assigned']);
        $student = $visible->reporter;
        $hidden = Issue::factory()->create();
        foreach ([$visible, $hidden] as $issue) {
            $issue->followers()->attach([$student->id, $staff->id]);
        }
        Issue::factory()->create(['reporter_id' => $student->id, 'assigned_to' => $staff->id]);
        $deleted = Issue::factory()->create();
        $deleted->delete();

        // Only the description and room match, exercising both sets of OR conditions.
        $url = '/api/v1/issues?q=campus&location=Study';
        $this->getJson($url)->assertUnauthorized();
        foreach ([$student, $staff] as $user) {
            Sanctum::actingAs($user);
            $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2);
            $this->getJson($url.'&following=1')->assertOk()->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $visible->id);
        }
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson($url.'&following=1')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_contract_aliases_combine_with_priority_status_and_literal_search(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $category = Category::factory()->create();
        $reports = Issue::factory()->state([
            'category_id' => $category->id, 'priority' => 'high',
            'title' => 'Battery at 10%_!', 'location_building' => 'Lab A_1',
        ]);
        $match = $reports->create();
        $reports->create(['title' => 'Battery at 100X!']);
        $reports->create(['location_building' => 'Lab AX1']);
        $reports->create(['category_id' => Category::factory()->create()->id]);
        $reports->create(['priority' => 'low']);
        $reports->create(['status' => 'acknowledged']);

        $url = '/api/v1/issues?priority=high&location=A_1';
        foreach (['search=10%25_!&status=open&category=', 'q=10%25_!&status=submitted&category_id='] as $filters) {
            $this->getJson($url.'&'.$filters.$category->id)->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $match->id);
        }
    }

    public function test_date_and_priority_pagination_keep_filters_and_break_ties_by_id(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $reports = Issue::factory()->state(['priority' => 'high', 'created_at' => '2026-12-01 00:00:00']);
        $first = $reports->create();
        $second = $reports->create();
        $low = $reports->create(['priority' => 'low', 'created_at' => '2026-12-01 23:59:59']);
        $reports->create(['created_at' => '2026-12-02 00:00:00']);
        $reports->create(['created_at' => '2026-11-30 23:59:59']);

        $url = '/api/v1/issues?date=2026-12-01';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $low->id)->assertJsonPath('meta.per_page', 10);
        $this->getJson($url.'&sort=oldest')->assertOk()->assertJsonPath('data.0.id', $first->id);
        $next = $this->getJson($url.'&sort=priority&per_page=2')->assertOk()
            ->assertJsonPath('meta.total', 3)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)->assertJsonPath('data.1.id', $first->id)->json('links.next');
        $this->getJson($next)->assertOk()->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $low->id)->assertJsonPath('links.next', null);
    }

    public function test_queue_and_vue_references_respect_visibility_and_combine_with_filters(): void
    {
        $staff = User::factory()->staff()->create();
        $department = Department::factory()->create();
        $visible = Issue::factory()->create([
            'assigned_to' => $staff->id, 'department_id' => $department->id, 'status' => 'assigned',
        ]);
        $visible->followers()->attach($staff->id);
        $hidden = Issue::factory()->create();
        $url = '/api/v1/issues?';

        foreach ([$staff, $visible->reporter] as $viewer) {
            Sanctum::actingAs($viewer);
            foreach (['search=CC-', 'q=%23', 'q='] as $prefix) {
                $this->getJson($url.$prefix.$hidden->id)->assertOk()->assertJsonPath('meta.total', 0);
                $this->getJson($url.$prefix.$visible->id)->assertOk()
                    ->assertJsonPath('data.0.id', $visible->id)
                    ->assertJsonPath('data.0.following', $viewer->is($staff));
            }
            $this->getJson($url.'search=CC-'.$visible->id.'&status=resolved')
                ->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->getJson($url.'q=cc-'.$visible->id)->assertOk()
            ->assertJsonPath('data.0.location', 'Library, Ground, Study area')
            ->assertJsonPath('data.0.category', $visible->category->name)
            ->assertJsonPath('data.0.department', $department->name);
    }

    public function test_unassigned_queue_uses_exact_building_and_excludes_finished_or_deleted_work(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $reports = Issue::factory()->state(['location_building' => 'Block A']);
        $waiting = $reports->create(['status' => 'acknowledged']);
        $reports->create(['location_building' => 'Block AB']);
        $reports->create(['status' => 'assigned', 'assigned_to' => User::factory()->staff()->create()->id]);
        $reports->resolved()->create();
        $reports->create(['status' => 'closed']);
        $reports->create()->delete();

        $this->getJson('/api/v1/issues?building=Block%20A&unassigned=1')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $waiting->id)
            ->assertJsonPath('data.0.department', null);
    }

    public function test_invalid_or_conflicting_filters_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $invalid = [
            'q' => str_repeat('a', 101), 'location' => ['Library'], 'date' => '2026-02-30',
            'category_id' => 999999, 'priority' => 'urgent', 'status' => 'missing',
            'building' => ['A'], 'unassigned' => 'all',
            'following' => 2, 'sort' => 'title', 'page' => 0, 'per_page' => 101,
        ];
        $this->getJson('/api/v1/issues?'.http_build_query($invalid))->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($invalid));
        $this->getJson('/api/v1/issues?date=9999-12-31')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->getJson('/api/v1/issues?q=light&search=desk')->assertUnprocessable();
        $ids = Category::factory()->count(2)->create()->modelKeys();
        $this->getJson("/api/v1/issues?category={$ids[0]}&category_id={$ids[1]}")->assertUnprocessable();
    }
}
