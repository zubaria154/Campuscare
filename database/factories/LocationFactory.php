<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class LocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'building' => 'Block '.Str::random(10),
            'floor' => 'Ground',
            'is_active' => true,
        ];
    }
}
