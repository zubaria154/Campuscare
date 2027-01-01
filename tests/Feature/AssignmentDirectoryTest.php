<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class AssignmentDirectoryTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    private const URL = '/api/v1/directory';

    public function test_only_a_current_admin_portal_session_can_query_the_directory(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $user) {
            $this->signInAs($user);
            $this->getJson(self::URL)->assertForbidden()->assertJsonMissingPath('staff');
            $this->getJson(self::URL.'?department_id=0')->assertForbidden();
        }

        $admin = User::factory()->admin()->create();
        $this->signInAs($admin);
        $admin->increment('session_version');
        $this->getJson(self::URL)->assertForbidden();

        foreach (['disabled', 'pending'] as $status) {
            $this->signInAs(User::factory()->admin()->create(['status' => $status]));
            $this->getJson(self::URL)->assertForbidden();
        }
    }

    public function test_directory_lists_only_assignable_staff_and_limits_exposed_fields(): void
    {
        $it = Department::factory()->create(['name' => 'IT', 'slas_hours' => 24]);
        $arts = Department::factory()->create(['name' => 'Arts', 'slas_hours' => 48]);
        $first = User::factory()->staff()->create(['name' => 'Zoe', 'department_id' => $it->id]);
        $second = User::factory()->staff()->create(['name' => 'Ari', 'department_id' => $arts->id]);
        $third = User::factory()->staff()->create(['name' => 'Ari', 'department_id' => $it->id]);
        User::factory()->staff()->create(['department_id' => null]);
        User::factory()->staff()->create(['department_id' => $it->id, 'status' => 'disabled']);
        User::factory()->staff()->create(['department_id' => $it->id, 'status' => 'pending']);
        User::factory()->create(['department_id' => $it->id]);
        $this->signInAs(User::factory()->admin()->create(['department_id' => $it->id]));

        $response = $this->getJson(self::URL)->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame([
            ['id' => $arts->id, 'name' => 'Arts', 'slas_hours' => 48],
            ['id' => $it->id, 'name' => 'IT', 'slas_hours' => 24],
        ], $response->json('departments'));
        $this->assertSame([
            ['id' => $second->id, 'name' => 'Ari', 'department_id' => $arts->id],
            ['id' => $third->id, 'name' => 'Ari', 'department_id' => $it->id],
            ['id' => $first->id, 'name' => 'Zoe', 'department_id' => $it->id],
        ], $response->json('staff'));
        $this->assertSame(Category::count(), count($response->json('categories')));
        $this->assertIsBool($response->json('categories.0.is_active'));
        $this->getJson(self::URL.'?department_id='.$it->id)->assertOk()
            ->assertJsonCount(2, 'departments')->assertJsonCount(2, 'staff')
            ->assertJsonPath('staff.0.id', $third->id)->assertJsonPath('staff.1.id', $first->id);
    }

    public function test_empty_teams_and_invalid_filters_are_distinct(): void
    {
        $this->signInAs(User::factory()->admin()->create());
        $this->getJson(self::URL)->assertOk()->assertJsonPath('staff', [])->assertJsonPath('departments', []);
        $empty = Department::factory()->create();
        User::factory()->staff()->create(['department_id' => Department::factory()->create()->id]);
        $this->getJson(self::URL.'?department_id='.$empty->id)->assertOk()->assertJsonPath('staff', []);
        foreach (['', '0', 'abc', '999999', '1.5'] as $value) {
            $this->getJson(self::URL.'?department_id='.$value)
                ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        }
    }

    public function test_assignment_accepts_lookup_ids_and_rechecks_stale_selections(): void
    {
        $department = Department::factory()->create(['slas_hours' => 36]);
        $tech = User::factory()->staff()->create(['department_id' => $department->id]);
        $issue = Issue::factory()->create(['status' => 'acknowledged']);
        $this->signInAs(User::factory()->admin()->create());
        $candidate = $this->getJson(self::URL)->assertOk()->json('staff.0');
        $body = [
            'status' => 'assigned',
            'department_id' => $candidate['department_id'],
            'assigned_to' => $candidate['id'],
        ];
        $endpoint = "/api/v1/issues/{$issue->id}/status";

        $tech->status = 'disabled';
        $tech->save();
        $this->patchJson($endpoint, $body)->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
        $this->getJson(self::URL)->assertJsonPath('staff', []);
        $this->assertSame('acknowledged', $issue->refresh()->status);

        $tech->status = 'active';
        $tech->department_id = Department::factory()->create()->id;
        $tech->save();
        $this->patchJson($endpoint, $body)->assertUnprocessable()->assertJsonValidationErrors('assigned_to');

        $tech->department_id = $department->id;
        $tech->save();
        $this->patchJson($endpoint, $body)->assertOk()->assertJsonPath('assigned_to', $tech->id)
            ->assertJsonPath('department_id', $department->id)->assertJsonPath('target_hours', 36);
    }
}
