<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'email' => Str::uuid().'@example.invalid',
            'name' => 'Test Student',
            'role' => UserRole::Student->value,
            'status' => 'active',
            'password' => Str::random(48),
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
