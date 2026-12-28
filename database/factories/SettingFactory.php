<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class SettingFactory extends Factory
{
    public function definition(): array
    {
        return ['key' => 'campus.'.Str::lower(Str::random(10)), 'value' => '48'];
    }
}
