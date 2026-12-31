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
            'changed_by' => fn (array $attributes) => Issue::findOrFail($attributes['issue_id'])->reporter_id,
            'new_status' => IssueStatus::Submitted->value,
        ];
    }
}
