<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::forceCreate(['name' => $role, 'role' => $role, 'email' => $role.'@example.org',
            'password' => bin2hex(random_bytes(16)), 'status' => 'active']);
    }

    public function test_pending_registration_validation_and_password(): void
    {
        $password = bin2hex(random_bytes(16));
        $data = ['name' => 'Demo', 'email' => 'Demo@example.org', 'password' => $password, 'password_confirmation' => $password];
        $url = '/api/v1/register';
        $this->postJson($url, $data + ['role' => 'admin', 'status' => 'active'])->assertUnprocessable();
        $this->postJson($url, ['password_confirmation' => 'wrong'] + $data)->assertUnprocessable();
        $this->postJson($url, $data)->assertCreated()->assertExactJson(['status' => 'pending']);
        $student = User::sole();
        $this->assertSame('student', $student->role);
        $this->assertSame('demo@example.org', $student->email);
        $this->assertTrue(Hash::check($password, $student->password));
        $this->postJson($url, $data)->assertUnprocessable();
        $this->postJson('/api/v1/login', $data)->assertUnauthorized();
    }

    public function test_admin_review_and_account_access(): void
    {
        $student = $this->account('student');
        $student->forceFill(['status' => 'pending'])->save();
        $admin = $this->account('admin');
        $url = '/api/v1/students/'.$student->id;
        Sanctum::actingAs($this->account('staff'));
        $this->patchJson($url, ['action' => 'approve'])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/students?status=pending')->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.password');
        $this->patchJson($url, ['action' => 'approve'])->assertNoContent();
        $this->patchJson($url, ['action' => 'approve'])->assertUnprocessable();
        $this->patchJson('/api/v1/students/'.$admin->id, ['action' => 'disable'])->assertNotFound();
        $this->patchJson($url, ['action' => 'disable'])->assertNoContent();
        Sanctum::actingAs($student->refresh());
        $this->getJson('/api/v1/me')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->patchJson($url, ['action' => 'restore'])->assertNoContent();
        $this->assertSame(1, (int) $student->refresh()->session_version);
        $this->assertSame('active', $student->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_profile_and_email_ownership(): void
    {
        $student = $this->account('student');
        $password = bin2hex(random_bytes(16));
        $student->update(['password' => $password]);
        Sanctum::actingAs($student);
        $url = '/api/v1/me';
        $data = ['name' => 'Updated', 'email' => $student->email, 'phone' => '+60 12345678'];
        $this->getJson('/api/v1/students?status=active')->assertForbidden();
        $this->patchJson($url, $data + ['role' => 'admin'])->assertUnprocessable();
        $this->patchJson($url, $data + ['department_id' => 999])->assertUnprocessable();
        $this->patchJson($url, $data)->assertOk()->assertJsonPath('phone', $data['phone'])->assertJsonMissingPath('password');
        $data['email'] = 'changed@example.org';
        $this->patchJson($url, $data)->assertUnprocessable();
        $this->patchJson($url, $data + ['current_password' => $password])->assertOk()->assertJsonPath('email', $data['email']);
    }

    public function test_remember_me_sets_cookie_and_logout_rotates_token(): void
    {
        $student = $this->account('student');
        $password = bin2hex(random_bytes(16));
        $student->update(['password' => $password]);
        $cookie = auth('web')->getRecallerName();
        $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => $password, 'remember' => true])
            ->assertNoContent()->assertCookie($cookie);
        $token = $student->refresh()->getRememberToken();
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->assertNotSame($token, $student->refresh()->getRememberToken());
    }
}
