<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Service team '.Str::random(10),
            'is_service_team' => true,
            'resolution_sla_hours' => 24,
        ];
    }
}
