<?php

namespace Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Route;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Test-only-password-123';

    /** Skip until the backend and database work these tests depend on is merged. */
    protected function requireRoute(string $method, string $uri): void
    {
        $exists = collect(Route::getRoutes()->getRoutes())->contains(
            fn ($route) => in_array($method, $route->methods(), true)
                && preg_replace('/\{[^}]+\}/', '{}', $route->uri()) === $uri
        );
        if (! $exists || ! method_exists(UserFactory::class, 'staff')) {
            $this->markTestSkipped("Waiting for {$method} {$uri} and user factories");
        }
    }

    protected function makeUser(string $role = 'student')
    {
        $factory = \App\Models\User::factory();
        if ($role !== 'student') {
            $factory = $factory->{$role}();
        }

        return $factory->create(['password' => self::PASSWORD]);
    }

    /** Log in through the API and send that user's token on later requests. */
    protected function actingWithToken($user): static
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
