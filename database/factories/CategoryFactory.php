<?php

namespace Database\Factories;

use App\Enums\Priority;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Category '.Str::random(10),
            'default_priority' => Priority::Medium->value,
            'is_active' => true,
        ];
    }
}
