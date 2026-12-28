<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition(): array
    {
        $suffix = Str::lower(Str::random(12));

        return [
            'name' => "Campus user {$suffix}",
            'email' => "user-{$suffix}@campuscare.test",
            'email_verified_at' => now(),
            'password' => Str::password(32),
            'role' => UserRole::Student->value,
            'status' => UserStatus::Active->value,
        ];
    }

    public function staff(): static
    {
        return $this->state(['role' => UserRole::Staff->value]);
    }

    public function admin(): static
    {
        return $this->state(['role' => UserRole::Admin->value]);
    }
}
