<?php

namespace Tests\Feature;

use App\Events\IssueChanged;
use App\Jobs\PublishInboxUpdate;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class RealtimeTest extends TestCase
{
    use RefreshDatabase;
    use UsesIssueApi;

    private function enableBroadcasting(): void
    {
        Queue::fake();
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'test',
            'broadcasting.connections.pusher.secret' => 'local-test-only',
            'broadcasting.connections.pusher.app_id' => '123',
            'broadcasting.connections.pusher.options.cluster' => 'mt1',
        ]);
    }

    public function test_status_change_creates_one_private_inbox_item_per_participant(): void
    {
        $this->enableBroadcasting();
        $admin = User::factory()->admin()->create();
        $issue = Issue::factory()->create(['status' => 'submitted']);
        $this->signInAs($admin);
        $this->patchJson("/api/v1/issues/{$issue->id}/status", ['status' => 'acknowledged'])->assertOk();
        Queue::assertPushed(PublishInboxUpdate::class, fn ($job) => $job->queue === 'notifications'
            && count($job->ids) === 2 && in_array($issue->reporter_id, $job->ids) && in_array($admin->id, $job->ids));
        $this->signInAs($issue->reporter);
        $id = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data.status', 'acknowledged')->assertJsonMissingPath('data.0.notifiable_id')
            ->json('data.0.id');
        $url = "/api/v1/notifications/$id/read";
        $this->signInAs(User::factory()->create());
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
        $this->patchJson($url)->assertNotFound();
        $this->signInAs($issue->reporter);
        $this->patchJson($url)->assertNoContent();
        $this->patchJson($url)->assertNoContent();
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_private_note_does_not_signal_the_reporter(): void
    {
        $this->enableBroadcasting();
        $staff = User::factory()->staff()->create();
        $issue = Issue::factory()->create(['assigned_to' => $staff->id, 'status' => 'assigned']);
        $this->signInAs($staff);
        $this->postJson("/api/v1/issues/{$issue->id}/comments", ['body' => 'Staff only', 'is_internal' => true])
            ->assertCreated();
        Queue::assertPushed(PublishInboxUpdate::class, fn ($job) => $job->ids === [$staff->id]);
        $this->getJson('/api/v1/notifications')->assertJsonCount(1, 'data')->assertDontSee('Staff only');
        $this->signInAs($issue->reporter);
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_rollback_discards_inbox_rows_and_broadcasts(): void
    {
        $this->enableBroadcasting();
        $issue = Issue::factory()->create();
        DB::beginTransaction();
        event(new IssueChanged($issue, 'issue.status'));
        $this->assertDatabaseCount('notifications', 1);
        DB::rollBack();
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();
    }

    public function test_channel_authorization_requires_active_owner_and_valid_socket(): void
    {
        $this->enableBroadcasting();
        $user = User::factory()->create();
        $url = '/api/v1/broadcasting/auth';
        $body = ['channel_name' => 'private-users.'.$user->id, 'socket_id' => '123.456'];
        $this->postJson($url, $body)->assertUnauthorized();
        $this->signInAs($user);
        $this->postJson($url, ['socket_id' => 'bad'] + $body)->assertUnprocessable();
        $this->postJson($url, ['channel_name' => 'private-users.999'] + $body)->assertForbidden();
        $this->postJson($url, $body)->assertOk()->assertJsonStructure(['auth']);
        $user->forceFill(['status' => 'pending'])->save();
        $this->app['auth']->forgetGuards();
        $this->postJson($url, $body)->assertForbidden();
    }
}
