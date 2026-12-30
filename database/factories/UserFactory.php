<?php

namespace Database\Factories;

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
            'role' => 'student',
            'status' => 'active',
            'password' => Str::random(48),
        ];
    }
}
