<?php

namespace Tests\Integration;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// Adapt the nine QA scenarios from PR #16 to the first-party session API from #22.
class SessionIssueContractTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Test-only-password-123';

    private function login(string $role = 'student'): User
    {
        $user = User::factory()->create(['role' => $role, 'password' => self::PASSWORD]);
        $cookie = config('session.cookie');
        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertNoContent()->assertCookie($cookie);

        // Replay the encrypted cookie, not an authenticated guard cached by the test process.
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withHeader('Origin', config('app.url'))
            ->withUnencryptedCookie($cookie, $response->getCookie($cookie, false)->getValue());
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('id', $user->id)->assertJsonPath('role', $role)
            ->assertJsonPath('email', $user->email)->assertJsonMissingPath('password');

        return $user;
    }

    private function report(): array
    {
        return [
            'title' => 'Broken projector',
            'description' => 'The projector does not turn on.',
            'category_id' => Category::where('name', 'Electrical')->sole()->id,
            'location_building' => 'Library',
            'location_floor' => 'Ground',
            'location_room' => 'Study area',
            'priority' => 'medium',
        ];
    }

    public function test_registration_rejects_forged_roles_and_creates_pending_students_only(): void
    {
        $form = [
            'name' => 'Test Student',
            'email' => 'student@example.org',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
        $this->postJson('/api/v1/register', $form + ['role' => 'admin'])->assertUnprocessable();
        $this->assertDatabaseEmpty('users');
        $this->postJson('/api/v1/register', $form)->assertCreated()->assertExactJson(['status' => 'pending']);
        $this->assertDatabaseHas('users', ['email' => $form['email'], 'role' => 'student', 'status' => 'pending']);
        $this->postJson('/api/v1/login', $form)->assertUnauthorized();
    }

    public function test_invalid_password_cannot_start_a_session(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnauthorized()->assertJsonMissingPath('token');
        $this->assertGuest('web');
    }

    public function test_guest_cannot_read_a_profile(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_invalidates_the_original_session_cookie(): void
    {
        $this->login();
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_reporter_can_submit_read_and_edit_but_cannot_delete(): void
    {
        $owner = $this->login();
        $form = $this->report();
        $id = $this->postJson('/api/v1/issues', $form)->assertCreated()
            ->assertJson(['data' => $form + ['reporter_id' => $owner->id, 'status' => 'submitted']])
            ->json('data.id');
        $url = "/api/v1/issues/{$id}";
        $this->getJson($url)->assertOk()->assertJsonPath('data.title', $form['title']);
        $this->patchJson($url, ['title' => 'Projector failure'])->assertOk()
            ->assertJsonPath('data.title', 'Projector failure');
        $this->deleteJson($url)->assertForbidden();
        $this->assertNotSoftDeleted('issues', ['id' => $id]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'submitted');
    }

    public function test_only_admin_can_soft_delete_and_the_action_is_audited(): void
    {
        $issue = Issue::factory()->create();
        $url = "/api/v1/issues/{$issue->id}";
        $this->login('staff');
        $this->deleteJson($url)->assertForbidden();
        $this->assertDatabaseEmpty('audit_logs');
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $admin = $this->login('admin');
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted($issue);
        $log = AuditLog::sole();
        $this->assertSame('issue.deleted', $log->action);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($issue->id, $log->details['issue_id']);
        $this->getJson($url)->assertNotFound();
    }

    public function test_another_student_cannot_read_change_or_delete_a_report(): void
    {
        $issue = Issue::factory()->create();
        $this->login();
        $url = "/api/v1/issues/{$issue->id}";
        $this->getJson($url)->assertForbidden();
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertDatabaseEmpty('audit_logs');
        $this->assertNotSoftDeleted($issue);
    }

    public function test_admin_can_advance_workflow_but_cannot_rewrite_the_report(): void
    {
        $issue = Issue::factory()->create();
        $this->login('admin');
        $url = "/api/v1/issues/{$issue->id}";
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $this->assertSame('medium', $issue->refresh()->priority);
        $this->assertDatabaseEmpty('audit_logs');
        $this->patchJson($url.'/status', ['status' => 'acknowledged'])->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');
    }

    public function test_staff_cannot_submit_a_report(): void
    {
        $this->login('staff');
        $this->postJson('/api/v1/issues', $this->report())->assertForbidden();
        $this->assertDatabaseEmpty('issues');
    }

    public function test_retrying_a_patch_preserves_one_audit_entry_without_report_text(): void
    {
        $owner = $this->login();
        $issue = Issue::factory()->create(['reporter_id' => $owner->id]);
        $url = "/api/v1/issues/{$issue->id}";
        $edit = ['description' => 'Private report text', 'priority' => $issue->priority];
        $this->patchJson($url, $edit)->assertOk()->assertJsonPath('data.description', $edit['description']);
        $stamp = $issue->refresh()->updated_at;
        $this->travel(1)->minute();
        $this->patchJson($url, $edit)->assertOk();
        $this->assertTrue($stamp->equalTo($issue->refresh()->updated_at));
        $log = AuditLog::sole();
        $this->assertSame('issue.updated', $log->action);
        $this->assertSame($owner->id, $log->user_id);
        $this->assertEquals([
            'issue_id' => $issue->id, 'status' => 'submitted', 'fields' => ['description'],
        ], $log->details);
    }

    public function test_put_requires_the_full_report_and_audits_the_replacement(): void
    {
        $owner = $this->login();
        $issue = Issue::factory()->create(['reporter_id' => $owner->id]);
        $url = "/api/v1/issues/{$issue->id}";
        $this->putJson($url, ['title' => 'Incomplete'])->assertUnprocessable();
        $this->assertDatabaseEmpty('audit_logs');
        $form = $this->report();
        $this->putJson($url, $form)->assertOk()->assertJson(['data' => $form]);
        $this->assertDatabaseHas('issues', $form + ['id' => $issue->id, 'reporter_id' => $owner->id]);
        $log = AuditLog::sole();
        $this->assertSame('issue.updated', $log->action);
        $this->assertEqualsCanonicalizing(['title', 'description', 'category_id'], $log->details['fields']);
    }

    public function test_rejected_edits_do_not_write_audit_or_history(): void
    {
        $owner = $this->login();
        $issue = Issue::factory()->create(['reporter_id' => $owner->id]);
        $url = "/api/v1/issues/{$issue->id}";
        foreach ([['status' => 'resolved'], ['reporter_id' => 99], ['priority' => 'urgent']] as $invalid) {
            $this->patchJson($url, $invalid)->assertUnprocessable();
        }
        $issue->forceFill(['status' => 'closed'])->save();
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $this->assertSame('medium', $issue->refresh()->priority);
        $this->assertDatabaseEmpty('audit_logs');
        $this->assertDatabaseEmpty('issue_history');
    }

    public function test_failed_audit_write_rolls_back_the_transaction(): void
    {
        $owner = $this->login();
        $issue = Issue::factory()->create(['reporter_id' => $owner->id]);
        $faultTriggered = false;
        DB::listen(function (QueryExecuted $query) use (&$faultTriggered) {
            if (str_starts_with(strtolower($query->sql), 'insert into') && str_contains($query->sql, 'audit_logs')) {
                $faultTriggered = true;
                throw new RuntimeException('Simulated audit failure');
            }
        });
        $this->patchJson("/api/v1/issues/{$issue->id}", ['priority' => 'high'])->assertServerError();
        $this->assertTrue($faultTriggered);
        $this->assertSame('medium', $issue->refresh()->priority);
        $this->assertDatabaseEmpty('audit_logs');
        $this->assertDatabaseEmpty('notifications');
    }
}
