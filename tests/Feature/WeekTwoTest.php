<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class WeekTwoTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Example-password-123';

    private function token(string $token): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($token);
    }

    private function login(User $user): string
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertOk()->json('token');
        $this->token($token);
        return $token;
    }

    private function user(string $role = 'student'): User
    {
        return User::factory()->create(['role' => $role, 'password' => self::PASSWORD]);
    }

    public function test_registration_requires_approval_and_fresh_login(): void
    {
        $data = [
            'email' => 'Test@campuscare.test', 'name' => 'Student', 'role' => 'admin',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ];
        $result = $this->postJson('/api/v1/auth/register', $data)->assertCreated()
            ->assertJsonPath('user.role', 'student')->assertJsonPath('user.status', 'pending')
            ->assertJsonMissingPath('user.password');
        $id = $result->json('user.id');
        $this->postJson('/api/v1/auth/register', $data)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', $data)->assertForbidden();
        $this->token($result->json('token'));
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson('/api/v1/issues')->assertForbidden();
        $this->login($this->user());
        $this->patchJson("/api/v1/users/$id/approve")->assertForbidden();
        $this->login($this->user('admin'));
        $this->patchJson("/api/v1/users/$id/approve")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.approved']);
        $this->token($result->json('token'));
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->login(User::findOrFail($id));
        $this->getJson('/api/v1/issues')->assertOk();
    }

    public function test_expiry_remember_and_revocation(): void
    {
        $user = $this->user();
        $short = $this->login($user);
        $long = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => self::PASSWORD, 'remember' => true,
        ])->assertOk()->json('token');
        $this->travel(3)->hours();
        $this->token($short);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->token($long);
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->token($long);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_access_stops_after_session_reset_or_disable(): void
    {
        $user = $this->user();
        $token = $this->login($user);
        $user->increment('session_version');
        $this->token($token);
        $this->getJson('/api/v1/issues')->assertForbidden();
        $token = $this->login($user);
        $user->status = 'disabled';
        $user->save();
        $this->token($token);
        $this->getJson('/api/v1/issues')->assertForbidden();
        $this->getJson('/api/v1/auth/me')->assertForbidden();
    }

    private function report(): array
    {
        return [
            'title' => 'Broken light', 'description' => 'Light flickers above desk.',
            'category_id' => Category::factory()->create()->id, 'location' => 'Library, Ground, Desk',
        ];
    }

    public function test_visibility_edit_lock_and_audited_soft_delete(): void
    {
        $owner = $this->login($this->user());
        $data = $this->report();
        $this->postJson('/api/v1/issues', $data + ['status' => 'closed'])->assertUnprocessable();
        $id = $this->postJson('/api/v1/issues', $data)->assertCreated()
            ->assertJsonPath('status', 'submitted')->assertJsonPath('location_room', 'Desk')->json('id');
        $url = "/api/v1/issues/$id";
        $this->assertDatabaseHas('issue_history', ['issue_id' => $id, 'new_status' => 'submitted']);
        $this->getJson('/api/v1/issues?status=open')->assertJsonCount(1, 'data');
        $this->patchJson($url, ['title' => 'Light failure'])->assertOk();
        $this->deleteJson($url)->assertForbidden();
        $this->login($this->user());
        $this->getJson('/api/v1/issues')->assertJsonCount(0, 'data');
        $this->getJson($url)->assertForbidden();
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $staff = $this->user('staff');
        $this->login($staff);
        $this->postJson('/api/v1/issues', $data)->assertForbidden();
        $this->getJson($url)->assertForbidden();
        Issue::whereKey($id)->update(['assigned_to' => $staff->id, 'status' => 'assigned']);
        $this->getJson($url)->assertOk();
        $this->token($owner);
        $this->patchJson($url, ['priority' => 'high'])->assertForbidden();
        $this->login($this->user('admin'));
        $this->patchJson($url, ['priority' => 'high'])->assertOk()->assertJsonPath('priority', 'high');
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted('issues', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'issue.deleted']);
        $this->getJson($url)->assertNotFound();
    }

    public function test_photo_requires_valid_signature_and_visibility(): void
    {
        Storage::fake('local');
        $owner = $this->login($this->user());
        $data = $this->report();
        $this->postJson('/api/v1/issues', $data + [
            'photo' => UploadedFile::fake()->createWithContent('bad.png', 'text'),
        ])->assertUnprocessable();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $url = $this->postJson('/api/v1/issues', $data + [
            'photo' => UploadedFile::fake()->createWithContent('light.png', $png),
        ])->assertCreated()->assertJsonMissingPath('attachments.0.filepath')->json('attachments.0.url');
        $this->getJson($url)->assertOk();
        $this->getJson($url.'x')->assertForbidden();
        $this->login($this->user());
        $this->getJson($url)->assertForbidden();
        $this->token($owner);
        $this->travel(11)->minutes();
        $this->getJson($url)->assertForbidden();
    }
}
