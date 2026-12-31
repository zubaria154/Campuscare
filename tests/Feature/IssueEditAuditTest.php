<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use RuntimeException;

class IssueEditAuditTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    public function test_edit_logs_only_changed_field_names_and_skips_retries(): void
    {
        $issue = Issue::factory()->create();
        $this->signInAs($issue->reporter);
        $url = "/api/v1/issues/{$issue->id}";
        $changes = ['title' => 'New title', 'description' => 'Private details', 'priority' => $issue->priority];

        $this->travel(1)->minute();
        $this->patchJson($url, $changes)->assertOk()->assertJsonPath('title', 'New title');
        $editedAt = $issue->refresh()->updated_at;
        $this->travel(1)->minute();
        $this->patchJson($url, $changes)->assertOk();
        $this->assertTrue($editedAt->equalTo($issue->refresh()->updated_at));

        $log = AuditLog::sole();
        $this->assertSame('issue.updated', $log->action);
        $this->assertSame($issue->reporter_id, $log->user_id);
        $this->assertEquals([
            'issue_id' => $issue->id,
            'status' => 'submitted',
            'fields' => ['title', 'description'],
        ], $log->details);
        $this->assertDatabaseEmpty('issue_history');
    }

    public function test_only_an_authorised_valid_edit_is_audited(): void
    {
        $issue = Issue::factory()->create(['status' => 'assigned', 'assigned_to' => User::factory()->staff()]);
        $url = "/api/v1/issues/{$issue->id}";
        $this->signInAs($issue->reporter);
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->signInAs($admin);
        $this->putJson($url, ['priority' => 'high', 'status' => 'closed'])->assertUnprocessable();
        $this->assertDatabaseEmpty('audit_logs');
        $this->assertSame('medium', $issue->refresh()->priority);

        $this->putJson($url, ['priority' => 'high'])->assertOk()->assertJsonPath('priority', 'high');
        $log = AuditLog::sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('issue.updated', $log->action);
        $this->assertEquals([
            'issue_id' => $issue->id, 'status' => 'assigned', 'fields' => ['priority'],
        ], $log->details);
    }

    public function test_a_cancelled_audit_cannot_leave_an_unaudited_edit(): void
    {
        $issue = Issue::factory()->create();
        $this->signInAs($issue->reporter);
        $url = "/api/v1/issues/{$issue->id}";
        AuditLog::creating(fn () => false);
        $this->patchJson($url, ['priority' => 'high'])->assertServerError();
        $this->assertSame('medium', $issue->refresh()->priority);
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_failed_audit_write_rolls_back_the_edit(): void
    {
        $issue = Issue::factory()->create();
        $this->signInAs($issue->reporter);
        AuditLog::creating(function () {
            throw new RuntimeException('Simulated audit failure');
        });
        $this->withoutExceptionHandling();

        try {
            $this->patchJson("/api/v1/issues/{$issue->id}", ['priority' => 'high']);
            $this->fail('The edit must fail if its audit entry cannot be saved.');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated audit failure', $error->getMessage());
        }
        $this->assertSame('medium', $issue->refresh()->priority);
        $this->assertDatabaseEmpty('audit_logs');
    }
}
