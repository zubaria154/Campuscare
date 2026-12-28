<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Factories\Factory;

class IssueHistoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'to_status' => IssueStatus::Submitted,
        ];
    }
}
