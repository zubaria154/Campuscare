<?php

namespace Tests\Feature;

class AuthTest extends ApiTestCase
{
    public function test_register_creates_a_student_even_if_a_role_is_forged(): void
    {
        $this->requireRoute('POST', 'api/v1/auth/register');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Student',
            'email' => 'student@example.org',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => 'admin',
        ])->assertCreated()->assertJsonPath('user.role', 'student')->assertJsonStructure(['token']);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->requireRoute('POST', 'api/v1/auth/login');
        $user = $this->makeUser();

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong']);

        $this->assertContains($response->status(), [401, 422]);
        $response->assertJsonMissingPath('token');
    }

    public function test_guest_cannot_read_profile(): void
    {
        $this->requireRoute('GET', 'api/v1/auth/me');

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->requireRoute('POST', 'api/v1/auth/logout');
        $user = $this->makeUser();

        $this->actingWithToken($user)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('email', $user->email);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
