<?php

namespace Tests;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_counts_scope_time_sla_and_soft_deletes(): void
    {
        $this->seed();
        $url = '/api/v1/dashboard';
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs(User::where('role', 'student')->firstOrFail());
        $this->getJson($url)->assertForbidden();
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->assertSame(4, Issue::where("target_hours", 48)->count());
        $start = today()->subDay();
        foreach (['closed' => 48, 'resolved' => 72] as $status => $hours) {
            Issue::where('status', $status)->update(['created_at' => $start->copy()->subDays(5), 'resolved_at' => $start->copy()->subDays(5)->addHours($hours)]);
        }
        \Illuminate\Support\Facades\DB::table('departments')->update(['slas_hours' => 100]);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 6)->assertJsonPath('open', 4)
            ->assertJsonPath('resolved', 2)->assertJsonPath('mean_hours', 60)->assertJsonPath('sla', 50)
            ->assertJsonPath('met', 1)->assertJsonPath('eligible', 2)->assertJsonPath('rating', 5)
            ->assertJsonPath('categories.0.qty', 6)->assertJsonPath('buildings.0.qty', 6);
        $this->getJson($url.'?days=2')->assertUnprocessable();
        Issue::where('status', 'closed')->update(['created_at' => today()->subDays(12)]);
        $this->getJson($url.'?days=7')->assertJsonPath('total', 5)->assertJsonPath('rating', null);
        Sanctum::actingAs(User::where('role', 'staff')->firstOrFail());
        $this->getJson($url)->assertJsonPath('total', 4)->assertJsonCount(2, 'queue')
            ->assertJsonMissingPath('categories')->assertJsonMissingPath('buildings');
        Issue::whereIn('status', ['closed', 'resolved'])->delete();
        $this->getJson($url)->assertJsonPath('total', 2)->assertJsonPath('sla', null)->assertJsonPath('mean_hours', null);
    }

    public function test_rating_once_only_by_original_reporter_after_repair(): void
    {
        $this->seed();
        $item = Issue::where('status', 'resolved')->firstOrFail();
        $url = '/api/v1/issues/'.$item->id;
        $body = ['rating' => 4, 'comment' => 'Thank you'];
        Sanctum::actingAs($item->assignee);
        $this->postJson($url.'/feedback', $body)->assertForbidden();
        Sanctum::actingAs(User::factory()->create()->forceFill(['role' => 'student', 'status' => 'active']));
        $this->postJson($url.'/feedback', $body)->assertForbidden();
        Sanctum::actingAs($item->reporter);
        $this->postJson('/api/v1/issues/'.Issue::where('status', 'submitted')->firstOrFail()->id.'/feedback', $body)->assertConflict();
        foreach ([0, 6, 2.5] as $rating) {
            $this->postJson($url.'/feedback', ['rating' => $rating])->assertUnprocessable();
        }
        $this->postJson($url.'/feedback', $body)->assertCreated()->assertJsonPath('data.rating', 4);
        $this->postJson($url.'/feedback', $body)->assertConflict();
        $this->getJson($url)->assertJsonPath('data.review.comment', 'Thank you');
        Sanctum::actingAs($item->assignee);
        $this->getJson('/api/v1/dashboard')->assertJsonPath('rating', 4.5);
    }

    public function test_operations_roles_audit_and_cached_default(): void
    {
        $this->seed();
        $root = '/api/v1/operations/';
        $admin = User::where('role', 'admin')->firstOrFail();
        $password = bin2hex(random_bytes(16));
        $admin->update(['password' => $password]);
        $staff = User::where('role', 'staff')->firstOrFail();
        Sanctum::actingAs($staff);
        foreach (['settings', 'accounts', 'audit'] as $path) {
            $this->getJson($root.$path)->assertForbidden();
        }
        $this->putJson($root.'settings', ['hours' => 10])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson($root.'settings')->assertJsonPath('hours', 48);
        $this->putJson($root.'settings', ['hours' => 0])->assertUnprocessable();
        $this->putJson($root.'settings', ['hours' => 60])->assertOk();
        $this->getJson($root.'settings')->assertJsonPath('hours', 60);
        $body = ['role' => 'admin', 'current_password' => $password];
        $this->patchJson($root.'accounts/'.$admin->id, $body)->assertForbidden();
        $this->patchJson($root.'accounts/'.$staff->id, $body)->assertConflict();
        $target = User::factory()->create();
        $target->forceFill(['status' => 'active', 'role' => 'student'])->save();
        $url = $root.'accounts/'.$target->id;
        $this->patchJson($url, ['role' => 'admin'])->assertUnprocessable();
        $this->patchJson($url, ['role' => 'staff', 'current_password' => $password])->assertUnprocessable();
        $this->patchJson($url, ['role' => 'staff', 'department_id' => $staff->department_id, 'current_password' => $password])->assertNoContent();
        $this->assertSame('staff', $target->refresh()->role);
        $this->getJson($root.'audit')->assertJsonPath('data.0.action', 'account.role')->assertDontSee($password);
    }
}
