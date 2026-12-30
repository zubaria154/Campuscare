<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;

class ApiGuestResponseTest extends TestCase
{
    public static function acceptHeaders(): array
    {
        return [
            'wildcard' => ['*/*'],
            'browser' => ['text/html'],
            'explicit JSON' => ['application/json'],
        ];
    }

    #[DataProvider('acceptHeaders')]
    public function test_protected_api_returns_json_without_a_login_redirect(string $accept): void
    {
        // getJson would hide the original bug by forcing the JSON header.
        $this->get('/api/v1/issues', ['Accept' => $accept])
            ->assertUnauthorized()
            ->assertHeaderMissing('Location')
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_wildcard_validation_errors_keep_their_own_status(): void
    {
        $this->post('/api/v1/auth/login', [], ['Accept' => '*/*'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_web_guests_still_redirect_unless_they_request_json(): void
    {
        Route::get('/login', fn () => 'Sign in')->name('login');
        Route::get('/private', fn () => 'Private')->middleware('auth');
        Route::getRoutes()->refreshNameLookups();

        $this->get('/private', ['Accept' => 'text/html'])->assertRedirect('/login');
        $this->getJson('/private')->assertUnauthorized()->assertHeaderMissing('Location');
    }
}
