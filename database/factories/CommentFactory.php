<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'user_id' => User::factory()->staff(),
            'body' => 'We are checking the connection.',
            'is_internal' => false,
            'moderation_status' => ModerationStatus::Visible,
        ];
    }
}
