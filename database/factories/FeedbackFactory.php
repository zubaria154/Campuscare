<?php

namespace Database\Factories;

use App\Models\Issue;
use Illuminate\Database\Eloquent\Factories\Factory;

class FeedbackFactory extends Factory
{
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory()->resolved(),
            'rating' => 5,
            'comment' => 'The connection is stable again.',
        ];
    }
}
