<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Database\Seeders\CampusDemoSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;
use LogicException;

class CampusDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeat_run_preserves_accounts_and_six_stage_timelines(): void
    {
        $this->seed(CampusDemoSeeder::class);
        $accounts = User::orderBy('id')->pluck('password', 'email')->all();
        $this->seed(CampusDemoSeeder::class);

        $this->assertCount(5, $accounts);
        $this->assertSame($accounts, User::orderBy('id')->pluck('password', 'email')->all());
        $this->assertDatabaseCount('departments', 2);
        $this->assertDatabaseCount('issues', 7);
        $this->assertDatabaseCount('issue_history', 27);
        $this->assertDatabaseCount('bookmarks', 12);
        $this->assertDatabaseCount('comments', 4);
        $this->assertDatabaseCount('feedback', 2);

        $stages = ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed'];
        $this->assertSame($stages, Issue::orderBy('id')->pluck('status')->unique()->values()->all());
        foreach (Issue::all() as $issue) {
            $history = $issue->history()->orderBy('created_at')->get();
            $this->assertSame(array_slice($stages, 0, count($history)), $history->pluck('new_status')->all());
            $this->assertSame($issue->status, $history->last()->new_status);
            $this->assertSame($issue->assignee?->department_id, $issue->department_id);
            $this->assertSame($issue->department?->slas_hours, $issue->target_hours);
        }
    }

    public function test_dashboard_distinguishes_teams_time_windows_and_late_repairs(): void
    {
        $this->seed(CampusDemoSeeder::class);
        Sanctum::actingAs(User::where('role', 'admin')->sole());
        $this->getJson('/api/v1/issues?unassigned=1')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/dashboard?days=7')->assertOk()
            ->assertJson(['total' => 5, 'eligible' => 1, 'met' => 1, 'sla' => 100]);
        $this->getJson('/api/v1/dashboard?days=30')->assertOk()
            ->assertJson(['total' => 7, 'open' => 4, 'eligible' => 3, 'met' => 2, 'sla' => 66.7,
                'rating_count' => 2, 'rating' => 4])
            ->assertJsonCount(3, 'buildings')->assertJsonCount(3, 'categories');

        Sanctum::actingAs(User::where('email', 'network@demo.campuscare.test')->sole());
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJson(['total' => 2, 'open' => 1, 'rating_count' => 1, 'rating' => 5, 'sla' => 100]);
        Sanctum::actingAs(User::where('email', 'facilities@demo.campuscare.test')->sole());
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJson(['total' => 3, 'open' => 1, 'rating_count' => 1, 'rating' => 3, 'sla' => 50]);
    }

    public function test_followed_report_shows_private_replies_only_to_authorised_staff(): void
    {
        $this->seed(CampusDemoSeeder::class);
        $issue = Issue::where('status', 'in_progress')->sole();
        $url = "/api/v1/issues/{$issue->id}/comments";
        Sanctum::actingAs($issue->reporter);
        $this->getJson('/api/v1/issues?following=1&status=in_progress')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $issue->id);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
            ->assertDontSee('access point logs')->assertDontSee('spare unit');

        Sanctum::actingAs($issue->assignee);
        $messages = $this->getJson($url)->assertOk()->assertJsonCount(4, 'data')->json('data');
        // The group API returns the newest comments first, including replies before their parents.
        $this->assertSame([true, true, false, false], array_map('boolval', array_column($messages, 'is_internal')));
        $this->assertSame($messages[1]['id'], $messages[0]['parent_id']);
        $this->assertSame($messages[3]['id'], $messages[2]['parent_id']);
    }

    public function test_existing_account_or_department_prevents_all_demo_writes(): void
    {
        $user = User::factory()->create(['email' => 'admin@demo.campuscare.test']);
        $this->seed(CampusDemoSeeder::class);
        $this->assertSame('student', $user->refresh()->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseEmpty('departments');

        $user->delete();
        Department::factory()->create(['name' => 'Facilities (Demo)', 'slas_hours' => 96]);
        $this->seed(CampusDemoSeeder::class);
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseCount('departments', 1);
        $this->assertDatabaseHas('departments', ['name' => 'Facilities (Demo)', 'slas_hours' => 96]);
        $this->assertDatabaseEmpty('issues');
    }

    public function test_missing_active_category_rolls_back_the_whole_demo(): void
    {
        Category::where('name', 'Electrical')->update(['is_active' => false]);
        $this->expectException(ModelNotFoundException::class);
        try {
            $this->seed(CampusDemoSeeder::class);
        } finally {
            $this->assertDatabaseEmpty('users');
            $this->assertDatabaseEmpty('departments');
            $this->assertDatabaseEmpty('issues');
            $this->assertDatabaseEmpty('issue_history');
        }
    }

    public function test_rejects_production_even_if_artisan_confirmation_is_bypassed(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(LogicException::class);
        try {
            (new CampusDemoSeeder())->run();
        } finally {
            $this->app['env'] = 'testing';
            $this->assertDatabaseEmpty('users');
        }
    }
}
